<?php

declare(strict_types=1);

namespace Isent\Internal;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Sends a PSR-7 request with a timeout. PSR-18 has no timeout setting, so the timeout is applied for the clients
 * that take one per request (Guzzle and Symfony HttpClient); any other client uses its own configured timeouts.
 *
 * @internal
 */
final class Transport
{
    public function __construct(
        public readonly ClientInterface $client,
    ) {}

    /**
     * Never follows a redirect with Guzzle and Symfony HttpClient; other PSR-18 clients follow their own settings.
     * Callers injecting any PSR-18 client (including Guzzle or Symfony HttpClient) must not configure default
     * credentials or auth headers on it, as attachment downloads share the injected client instance.
     *
     * @param float $timeout Seconds for the whole exchange.
     * @param int|null $maxBytes Stop downloading a body past this size (Guzzle and Symfony HttpClient) with a
     *                           ResponseTooLarge, before the timeout; the caller checks what it reads too, for other
     *                           clients.
     *
     * @throws \Psr\Http\Client\ClientExceptionInterface
     * @throws ResponseTooLarge
     */
    public function send(RequestInterface $request, float $timeout, ?int $maxBytes = null): ResponseInterface
    {
        $client = $this->client;
        if ($client instanceof \GuzzleHttp\ClientInterface) {
            // The options sendRequest() would set, plus the timeout.
            $options = ['timeout' => $timeout, 'http_errors' => false, 'allow_redirects' => false];
            if ($maxBytes === null) {
                return $client->send($request, $options);
            }
            // cURL ignores an exception thrown from Guzzle's `progress` callback and keeps downloading, so the limit
            // is applied where cURL stops: on_headers (a declared length) and a sink that refuses the extra bytes.
            $sink = new CappedSink(\GuzzleHttp\Psr7\Utils::streamFor(\GuzzleHttp\Psr7\Utils::tryFopen('php://temp', 'w+')), $maxBytes);
            $options['sink'] = $sink;
            // mixed: Guzzle's MockHandler passes a queued closure here as it is.
            $options['on_headers'] = static function (mixed $response) use ($maxBytes): void {
                $declared = $response instanceof ResponseInterface ? $response->getHeaderLine('content-length') : '';
                if (ctype_digit($declared) && (int) $declared > $maxBytes) {
                    throw new ResponseTooLarge();
                }
            };
            try {
                $response = $client->send($request, $options);
            } catch (\Throwable $error) {
                if ($sink->overflowed()) {
                    throw new ResponseTooLarge(previous: $error);
                }

                throw $error;
            }
            if ($sink->overflowed()) {
                throw new ResponseTooLarge();
            }

            return $response;
        }
        if ($client instanceof \Symfony\Component\HttpClient\Psr18Client) {
            $options = ['timeout' => $timeout, 'max_duration' => $timeout, 'max_redirects' => 0];
            if ($maxBytes === null) {
                return $client->withOptions($options)->sendRequest($request);
            }
            // Symfony HttpClient catches this and returns 1 to cURL, which stops the transfer. What surfaces depends
            // on when it happened (a TransportException, or a failed read of the body), so the flag says why.
            $overflowed = false;
            $options['on_progress'] = static function (int $downloaded, int $total) use ($maxBytes, &$overflowed): void {
                if ($total > $maxBytes || $downloaded > $maxBytes) {
                    $overflowed = true;

                    throw new ResponseTooLarge();
                }
            };
            try {
                $response = $client->withOptions($options)->sendRequest($request);
                // The body streams lazily: read it here, where a cut-off can be told from another failure.
                $body = $response->getBody();
                $bytes = '';
                while (!$body->eof()) {
                    $chunk = $body->read(65_536);
                    if ($chunk === '') {
                        break;
                    }
                    $bytes .= $chunk;
                    if (\strlen($bytes) > $maxBytes) {
                        $body->close();

                        throw new ResponseTooLarge();
                    }
                }

                return $response->withBody($client->createStream($bytes));
            } catch (ResponseTooLarge $error) {
                throw $error;
            } catch (\Throwable $error) {
                if ($overflowed) {
                    throw new ResponseTooLarge(previous: $error);
                }

                throw $error;
            }
        }

        return $client->sendRequest($request);
    }

    /**
     * Whether a transport failure was the timeout: the client says so, or the attempt took the whole timeout.
     */
    public static function isTimeout(\Throwable $error, float $elapsed, float $timeout): bool
    {
        if ($elapsed >= $timeout) {
            return true;
        }

        return preg_match('/timed? ?out|timeout|max duration|cURL error 28/i', $error->getMessage()) === 1;
    }
}
