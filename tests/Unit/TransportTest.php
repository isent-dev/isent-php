<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Isent\Client;
use Isent\Exception\ErrorName;
use Isent\Exception\IsentException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The timeout reaches the HTTP clients that take one per request.
 */
final class TransportTest extends TestCase
{
    private const LIST = '{"object":"list","has_more":false,"data":[]}';

    public function testGuzzleGetsTheTimeoutAndKeepsPsr18Semantics(): void
    {
        $seen = [];
        $mock = new MockHandler([
            static function (RequestInterface $request, array $options) use (&$seen): Response {
                $seen[] = $options;

                return new Response(200, [], self::LIST);
            },
            static function (RequestInterface $request, array $options) use (&$seen): Response {
                $seen[] = $options;

                return new Response(404, [], '{"statusCode":404,"name":"not_found","message":"No."}');
            },
        ]);
        $client = new Client('is_test_key', 'https://api.test/v1', timeout: 12.0, httpClient: new \GuzzleHttp\Client(['handler' => HandlerStack::create($mock)]));

        $client->domains->list(['timeout' => 3]);
        self::assertSame(3.0, $seen[0]['timeout']);
        self::assertFalse($seen[0]['allow_redirects']);

        try {
            $client->domains->get('dom_x');
            self::fail('Expected not_found');
        } catch (IsentException $error) {
            self::assertSame('not_found', $error->getName(), 'http_errors is off: the answer is read, not thrown by Guzzle');
        }
        self::assertSame(12.0, $seen[1]['timeout']);
    }

    public function testAGuzzleTimeoutIsATimeout(): void
    {
        $mock = new MockHandler([new ConnectException('cURL error 28: Operation timed out after 1001 milliseconds', new Request('GET', 'https://api.test/v1/domains'))]);
        $client = new Client('is_test_key', 'https://api.test/v1', timeout: 1.0, maxRetries: 0, httpClient: new \GuzzleHttp\Client(['handler' => HandlerStack::create($mock)]), requestFactory: new HttpFactory(), streamFactory: new HttpFactory());

        try {
            $client->domains->list();
            self::fail('Expected a timeout');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::TIMEOUT, $error->getName());
            self::assertInstanceOf(ConnectException::class, $error->getPrevious());
        }
    }

    public function testSymfonyHttpClientGetsTheTimeout(): void
    {
        $seen = [];
        $mock = new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen): MockResponse {
            $seen[] = $options;

            return new MockResponse(self::LIST, ['http_code' => 200]);
        });
        $client = new Client('is_test_key', 'https://api.test/v1', timeout: 7.5, httpClient: new Psr18Client($mock));

        $client->domains->list();

        self::assertSame(7.5, $seen[0]['timeout']);
        self::assertSame(7.5, $seen[0]['max_duration']);
        self::assertSame(0, $seen[0]['max_redirects'], 'API requests never follow a redirect');
    }

    public function testSymfonyHttpClientNeverFollowsARedirect(): void
    {
        $urls = [];
        $mock = new MockHttpClient(static function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://elsewhere.test/']]);
        });
        $client = new Client('is_test_key', 'https://api.test/v1', httpClient: new Psr18Client($mock));
        try {
            $client->domains->get('dom_1');
            self::fail('Expected an error.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::UNKNOWN_ERROR, $error->getName());
            self::assertSame(302, $error->getStatusCode());
        }
        self::assertSame(['https://api.test/v1/domains/dom_1'], $urls);
    }

    public function testAGuzzleDownloadStopsPastTheLimit(): void
    {
        $seen = [];
        $mock = new MockHandler([
            static function (RequestInterface $request, array $options) use (&$seen): Response {
                $seen[] = $options;

                // MockHandler copies the body into the sink, as Guzzle's handlers do while it arrives.
                return new Response(200, [], str_repeat('x', 3 * 1024 * 1024 + 1));
            },
        ]);
        $client = new Client('is_test_key', 'https://api.test/v1', httpClient: new \GuzzleHttp\Client(['handler' => HandlerStack::create($mock)]));
        try {
            $client->emails->send(['from' => 'a@acme.com', 'to' => 'b@example.com', 'subject' => 'x', 'attachments' => [['url' => 'https://files.test/big.bin']]]);
            self::fail('Expected an error.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
            self::assertStringContainsString('larger than 3 MB', $error->getMessage());
        }
        self::assertCount(1, $seen, 'the email is not sent');
        self::assertFalse($seen[0]['allow_redirects']);
        self::assertArrayHasKey('sink', $seen[0]);
        self::assertArrayNotHasKey('progress', $seen[0], 'cURL ignores an exception from the progress callback');
    }

    public function testAGuzzleDownloadWithADeclaredLengthPastTheLimitStopsAtTheHeaders(): void
    {
        // MockHandler calls on_headers with the response, as Guzzle's cURL handler does once the headers are in.
        $mock = new MockHandler([new Response(200, ['Content-Length' => (string) (10 * 1024 * 1024)], 'never read')]);
        $client = new Client('is_test_key', 'https://api.test/v1', httpClient: new \GuzzleHttp\Client(['handler' => HandlerStack::create($mock)]));
        try {
            $client->emails->send(['from' => 'a@acme.com', 'to' => 'b@example.com', 'subject' => 'x', 'attachments' => [['url' => 'https://files.test/big.bin']]]);
            self::fail('Expected an error.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
            self::assertStringContainsString('larger than 3 MB', $error->getMessage());
        }
    }

    public function testASymfonyDownloadStopsPastTheLimit(): void
    {
        $urls = [];
        $mock = new MockHttpClient(static function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return new MockResponse(str_repeat('x', 3 * 1024 * 1024 + 1), ['http_code' => 200]);
        });
        $client = new Client('is_test_key', 'https://api.test/v1', httpClient: new Psr18Client($mock));
        try {
            $client->emails->send(['from' => 'a@acme.com', 'to' => 'b@example.com', 'subject' => 'x', 'attachments' => [['url' => 'https://files.test/big.bin']]]);
            self::fail('Expected an error.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
            self::assertStringContainsString('larger than 3 MB', $error->getMessage());
        }
        self::assertSame(['https://files.test/big.bin'], $urls, 'the email is not sent');
    }
}
