<?php

declare(strict_types=1);

namespace Isent\Internal;

use Isent\ApiResponse;
use Isent\Client;
use Isent\Exception\ApiException;
use Isent\Exception\ErrorName;
use Isent\Exception\NetworkException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Builds, sends and retries requests, and turns answers into decoded JSON, raw bytes or an exception.
 *
 * Retries: only GETs and requests carrying an Idempotency-Key, on 429, 5xx (not 501) and network errors or timeouts,
 * up to maxRetries times. `retry-after` (seconds or an HTTP date) is honoured, but a wait over 60 s is not made:
 * the error is thrown instead. Otherwise the wait is full jitter over 0.5 s, 1 s, 2 s ... capped at 8 s.
 *
 * @internal
 */
final class Http
{
    private const BACKOFF_BASE = 0.5;
    private const BACKOFF_CAP = 8.0;
    private const MAX_RETRY_AFTER = 60.0;
    private const OPTIONS = ['idempotency_key', 'timeout', 'headers'];

    /** @var \Closure(float): void */
    private readonly \Closure $sleep;

    /**
     * @param array<string, string> $headers Sent with every request.
     * @param (\Closure(float): void)|null $sleep Waits between retries, in seconds.
     */
    public function __construct(
        private readonly string $apiKey,
        public readonly string $baseUrl,
        public readonly float $timeout,
        public readonly int $maxRetries,
        public readonly Transport $transport,
        public readonly RequestFactoryInterface $requestFactory,
        public readonly StreamFactoryInterface $streamFactory,
        private readonly array $headers = [],
        ?\Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (float $seconds): void {
            usleep((int) round($seconds * 1_000_000));
        };
    }

    /**
     * What var_dump() and print_r() show: never the API key, nor the values of the client's headers.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => '[redacted]',
            'baseUrl' => $this->baseUrl,
            'timeout' => $this->timeout,
            'maxRetries' => $this->maxRetries,
            'headers' => array_fill_keys(array_keys($this->headers), '[redacted]'),
        ];
    }

    /**
     * Sends a request and returns the decoded JSON body with its response.
     *
     * @param array<string, mixed> $query Wire names; null values are left out.
     * @param mixed $body A prepared body (see Body), or null for none.
     * @param array<string, mixed> $options Per-call options: idempotency_key, timeout, headers.
     *
     * @return array{mixed, ApiResponse}
     */
    public function request(string $method, string $path, array $query = [], mixed $body = null, bool $idempotent = false, array $options = []): array
    {
        return self::success($this->send($method, $path, $query, $body, $idempotent, $options, 'application/json'));
    }

    /**
     * Preserves every byte of successful downloads. Failures use the normal JSON error and retry handling.
     *
     * @param array<string, mixed> $options
     */
    public function download(string $path, array $options = []): string
    {
        $response = $this->send('GET', $path, [], null, false, $options, 'application/octet-stream');

        return (string) $response->getBody();
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     */
    private function send(string $method, string $path, array $query, mixed $body, bool $idempotent, array $options, string $accept): ResponseInterface
    {
        $options = self::options($options);
        $extra = $options['headers'];
        $key = null;
        if ($idempotent) {
            // A blank key counts as none: one is generated, so a retried send always carries a key.
            $key = self::nonBlank($options['idempotency_key']) ?? self::nonBlank($extra['idempotency-key'] ?? null) ?? Uuid::v7();
        }
        // Only the idempotent sends carry a key, their own: a client-wide one would make every later send a replay of
        // the first, and no other operation takes one.
        unset($extra['idempotency-key']);
        $defaults = self::lower($this->headers);
        unset($defaults['idempotency-key']);
        $headers = ['accept' => $accept, 'user-agent' => 'isent-php/' . Client::VERSION];
        foreach ([...$defaults, ...$extra] as $name => $value) {
            $headers[$name] = $value;
        }
        $headers['authorization'] = 'Bearer ' . $this->apiKey;
        $json = null;
        if ($body !== null) {
            $headers['content-type'] = 'application/json';
            $json = Json::encode($body);
        }
        if ($key !== null) {
            $headers['idempotency-key'] = $key;
        }
        $url = $this->baseUrl . $path . self::query($query);
        $timeout = $options['timeout'] ?? $this->timeout;
        $retryable = $method === 'GET' || $key !== null;

        for ($attempt = 0; ; ++$attempt) {
            $canRetry = $retryable && $attempt < $this->maxRetries;
            $started = microtime(true);
            try {
                $response = $this->transport->send($this->build($method, $url, $headers, $json), $timeout);
            } catch (ClientExceptionInterface $error) {
                $failure = self::networkError($error, microtime(true) - $started, $timeout);
                if (!$canRetry) {
                    throw $failure;
                }
                ($this->sleep)($this->backoff($attempt));

                continue;
            }

            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return $response;
            }
            $error = self::apiError($response);
            $transient = $status === 429 || ($status >= 500 && $status !== 501);
            if (!$canRetry || !$transient) {
                throw $error;
            }
            $retryAfter = self::retryAfter($response->getHeaderLine('retry-after'));
            if ($retryAfter !== null && $retryAfter > self::MAX_RETRY_AFTER) {
                throw $error;
            }
            ($this->sleep)($retryAfter ?? $this->backoff($attempt));
        }
    }

    /**
     * Encodes one path segment; `@` and `+` stay readable (contacts and suppressions by email address).
     *
     * @throws \InvalidArgumentException for an empty, "." or ".." segment: once the URL is normalised it would reach
     *                                   another endpoint ("/emails/.." is "/"). Nothing is sent.
     */
    public static function segment(string $value): string
    {
        if ($value === '' || $value === '.' || $value === '..') {
            throw new \InvalidArgumentException(\sprintf('A path parameter must be a non-empty string other than "." and "..", "%s" given.', $value));
        }

        return str_replace(['%40', '%2B'], ['@', '+'], rawurlencode($value));
    }

    /**
     * The HTTP-date forms (RFC 9110, 5.6.7): IMF-fixdate, RFC 850 and asctime. All are GMT; `!` resets the fields
     * a format leaves out, so nothing comes from the current time.
     */
    private const HTTP_DATES = ['!D, d M Y H:i:s \G\M\T', '!l, d-M-y H:i:s \G\M\T', '!D M j H:i:s Y'];

    /**
     * `retry-after` in seconds, from seconds or an HTTP date; null when absent or unreadable.
     */
    public static function retryAfter(string $value, ?int $now = null): ?float
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return max(0.0, (float) $value);
        }
        // asctime pads the day with a space ("Nov  6").
        $value = (string) preg_replace('/ +/', ' ', $value);
        // HTTP dates are always GMT: parse them in UTC, whatever the app's default time zone is.
        $utc = new \DateTimeZone('UTC');
        foreach (self::HTTP_DATES as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value, $utc);
            if ($date !== false) {
                return (float) max(0, $date->getTimestamp() - ($now ?? time()));
            }
        }

        return null;
    }

    /**
     * Full jitter: a random wait between 0 and min(8 s, 0.5 s * 2^attempt).
     */
    public function backoff(int $attempt): float
    {
        $ceiling = min(self::BACKOFF_CAP, self::BACKOFF_BASE * 2 ** $attempt);

        return $ceiling * (random_int(0, 1_000_000) / 1_000_000);
    }

    /**
     * Checks per-call options.
     *
     * @param array<string, mixed> $options
     *
     * @return array{idempotency_key: ?string, timeout: ?float, headers: array<string, string>}
     */
    public static function options(array $options): array
    {
        $unknown = array_diff(array_keys($options), self::OPTIONS);
        if ($unknown !== []) {
            throw new \InvalidArgumentException(\sprintf('Unknown request option "%s"; the options are %s.', implode('", "', $unknown), implode(', ', self::OPTIONS)));
        }
        $key = $options['idempotency_key'] ?? null;
        if ($key !== null && !\is_string($key)) {
            throw new \InvalidArgumentException('The idempotency_key option must be a string.');
        }
        $timeout = $options['timeout'] ?? null;
        if ($timeout !== null && (!\is_int($timeout) && !\is_float($timeout) || $timeout <= 0)) {
            throw new \InvalidArgumentException('The timeout option must be a positive number of seconds.');
        }
        $headers = $options['headers'] ?? [];
        if (!\is_array($headers)) {
            throw new \InvalidArgumentException('The headers option must be an array of name => value.');
        }
        $lower = [];
        foreach ($headers as $name => $value) {
            if (!\is_string($value)) {
                throw new \InvalidArgumentException(\sprintf('The header "%s" must be a string.', $name));
            }
            $lower[strtolower((string) $name)] = $value;
        }

        return ['idempotency_key' => $key, 'timeout' => $timeout === null ? null : (float) $timeout, 'headers' => $lower];
    }

    /**
     * @param array<string, string> $headers
     */
    private function build(string $method, string $url, array $headers, ?string $json): RequestInterface
    {
        $request = $this->requestFactory->createRequest($method, $url);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($json !== null) {
            $request = $request->withBody($this->streamFactory->createStream($json));
        }

        return $request;
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function query(array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            if ($value === null) {
                continue;
            }
            if (\is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif ($value instanceof \DateTimeInterface) {
                $value = Body::prepare($value, [], false);
            }
            if (!\is_scalar($value)) {
                throw new \InvalidArgumentException(\sprintf('The query parameter "%s" must be a scalar.', $name));
            }
            $pairs[] = rawurlencode($name) . '=' . rawurlencode((string) $value);
        }

        return $pairs === [] ? '' : '?' . implode('&', $pairs);
    }

    /**
     * @return array{mixed, ApiResponse}
     */
    private static function success(ResponseInterface $response): array
    {
        $meta = self::meta($response);
        $text = (string) $response->getBody();
        if (trim($text) === '') {
            return [null, $meta];
        }
        try {
            return [Json::decode($text), $meta];
        } catch (\JsonException $error) {
            throw new ApiException(ErrorName::UNKNOWN_ERROR, 'The API answered with a body that is not JSON.', $meta->statusCode, $meta->requestId(), $meta->headers, $error);
        }
    }

    private static function apiError(ResponseInterface $response): ApiException
    {
        $meta = self::meta($response);
        $body = null;
        try {
            $body = json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Reported below as unknown_error.
        }
        // The status code is the HTTP status: the body's copy of it is not trusted (mocks and proxies get it wrong).
        if (\is_array($body) && \is_string($body['name'] ?? null) && \is_string($body['message'] ?? null)) {
            return new ApiException($body['name'], $body['message'], $meta->statusCode, $meta->requestId(), $meta->headers);
        }
        $reason = $response->getReasonPhrase();
        $message = \sprintf('The API answered %d%s without an error body.', $meta->statusCode, $reason === '' ? '' : ' ' . $reason);

        return new ApiException(ErrorName::UNKNOWN_ERROR, $message, $meta->statusCode, $meta->requestId(), $meta->headers);
    }

    private static function networkError(ClientExceptionInterface $error, float $elapsed, float $timeout): NetworkException
    {
        if (Transport::isTimeout($error, $elapsed, $timeout)) {
            return new NetworkException(ErrorName::TIMEOUT, \sprintf('No answer within %s s.', self::seconds($timeout)), $error);
        }

        return new NetworkException(ErrorName::NETWORK_ERROR, 'The request failed: ' . $error->getMessage(), $error);
    }

    public static function meta(ResponseInterface $response): ApiResponse
    {
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = implode(', ', $values);
        }

        return new ApiResponse($response->getStatusCode(), $headers);
    }

    public static function seconds(float $seconds): string
    {
        return rtrim(rtrim(number_format($seconds, 3, '.', ''), '0'), '.');
    }

    private static function nonBlank(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? $value : null;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    private static function lower(array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            $out[strtolower($name)] = $value;
        }

        return $out;
    }
}
