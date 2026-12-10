<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Client;
use Isent\Exception\ApiException;
use Isent\Exception\ErrorName;
use Isent\Exception\IsentException;
use Isent\Exception\NetworkException;
use Isent\Internal\Http;
use Isent\Tests\Support\NetworkError;
use Isent\Tests\Support\TestCase;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

/**
 * Retries, idempotency keys, errors and response headers.
 */
final class HttpTest extends TestCase
{
    private const SEND = ['from' => 'Acme <hello@mail.acme.com>', 'to' => 'amira@example.com', 'subject' => 'Hi', 'text' => 'Hi'];

    private static function list(): ResponseInterface
    {
        return self::json(200, ['object' => 'list', 'has_more' => false, 'data' => []]);
    }

    private static function sent(): ResponseInterface
    {
        return self::json(200, ['id' => 'em_1'], ['idempotent-replayed' => 'true', 'ratelimit-limit' => '10', 'ratelimit-remaining' => '9', 'ratelimit-reset' => '1']);
    }

    private static function thrown(\Closure $call): IsentException
    {
        try {
            $call();
        } catch (IsentException $error) {
            return $error;
        }
        self::fail('Expected an IsentException.');
    }

    public function testSendsTheStandardHeaders(): void
    {
        $client = $this->clientWith(['headers' => ['X-Team' => 'growth']], self::list());
        $client->domains->list(['headers' => ['X-Trace' => 't1']]);

        $request = $this->http->last();
        self::assertSame('application/json', $request->getHeaderLine('accept'));
        self::assertSame('isent-php/' . Client::VERSION, $request->getHeaderLine('user-agent'));
        self::assertSame('growth', $request->getHeaderLine('x-team'));
        self::assertSame('t1', $request->getHeaderLine('x-trace'));
        self::assertSame('Bearer is_test_key', $request->getHeaderLine('authorization'));
    }

    public function testGeneratesAUuidV7IdempotencyKey(): void
    {
        $client = $this->client(self::sent());
        $client->emails->send(self::SEND);

        $key = $this->http->last()->getHeaderLine('idempotency-key');
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $key);
        $ms = hexdec(str_replace('-', '', substr($key, 0, 13)));
        self::assertEqualsWithDelta(microtime(true) * 1000, $ms, 5_000);
    }

    public function testEachSendGetsItsOwnKey(): void
    {
        $client = $this->client(self::sent(), self::sent());
        $client->emails->send(self::SEND);
        $client->emails->send(self::SEND);

        self::assertNotSame($this->http->requests[0]->getHeaderLine('idempotency-key'), $this->http->requests[1]->getHeaderLine('idempotency-key'));
    }

    public function testUsesTheCallersKey(): void
    {
        $client = $this->client(self::sent());
        $client->emails->send(self::SEND, ['idempotency_key' => 'order-42']);

        self::assertSame(['order-42'], $this->http->last()->getHeader('idempotency-key'));
    }

    public function testTakesTheKeyFromTheHeadersOptionOnce(): void
    {
        $client = $this->client(self::json(202, self::sample('EventAccepted')));
        $client->events->send(['event' => 'a.b', 'email' => 'a@example.com'], ['headers' => ['Idempotency-Key' => 'from-header']]);

        self::assertSame(['from-header'], $this->http->last()->getHeader('idempotency-key'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function blankKeys(): iterable
    {
        yield 'empty option' => [['idempotency_key' => '']];
        yield 'whitespace option' => [['idempotency_key' => '   ']];
        yield 'blank header' => [['headers' => ['idempotency-key' => ' ']]];
    }

    /**
     * @param array{idempotency_key?: string, headers?: array<string, string>} $options
     */
    #[DataProvider('blankKeys')]
    public function testABlankKeyCountsAsNone(array $options): void
    {
        $client = $this->clientWith(['maxRetries' => 1], self::error(503, 'internal_server_error'), self::json(200, ['data' => [['id' => 'em_1']]]));
        $client->emails->batch([self::SEND], $options);

        self::assertCount(2, $this->http->requests);
        $keys = array_map(static fn($r) => $r->getHeader('idempotency-key'), $this->http->requests);
        self::assertCount(1, $keys[0]);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $keys[0][0]);
        self::assertSame($keys[0], $keys[1], 'the retry reuses the key');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function idempotentOperations(): iterable
    {
        yield 'emails.send' => ['emails.send'];
        yield 'emails.batch' => ['emails.batch'];
        yield 'events.send' => ['events.send'];
    }

    /**
     * @param array{idempotency_key?: string, headers?: array<string, string>} $options
     */
    private static function callIdempotent(Client $client, string $operation, array $options): void
    {
        match ($operation) {
            'emails.send' => $client->emails->send(self::SEND, $options),
            'emails.batch' => $client->emails->batch([self::SEND], $options),
            default => $client->events->send(['event' => 'a.b', 'email' => 'a@example.com'], $options),
        };
    }

    /**
     * A client-wide Idempotency-Key would make every later send a replay of the first: the three idempotent operations
     * ignore it and send their own key, once. A per-call key (option or header) is used; a blank one counts as none.
     */
    #[DataProvider('idempotentOperations')]
    public function testAClientWideIdempotencyKeyIsIgnored(string $operation): void
    {
        $answer = match ($operation) {
            'emails.send' => static fn() => self::json(200, ['id' => 'em_1']),
            'emails.batch' => static fn() => self::json(200, ['data' => [['id' => 'em_1']]]),
            default => static fn() => self::json(202, self::sample('EventAccepted')),
        };
        $client = $this->clientWith(['headers' => ['Idempotency-Key' => 'client-wide']], ...array_map(static fn() => $answer(), range(1, 5)));
        self::callIdempotent($client, $operation, []);
        self::callIdempotent($client, $operation, []);
        self::callIdempotent($client, $operation, ['headers' => ['Idempotency-Key' => 'per-call-header']]);
        self::callIdempotent($client, $operation, ['idempotency_key' => 'per-call-option']);
        self::callIdempotent($client, $operation, ['idempotency_key' => ' ']);

        $keys = array_map(static fn($r) => $r->getHeader('idempotency-key'), $this->http->requests);
        foreach ([0, 1, 4] as $i) {
            self::assertCount(1, $keys[$i]);
            self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $keys[$i][0]);
        }
        self::assertNotSame($keys[0], $keys[1], 'each send gets its own key');
        self::assertSame(['per-call-header'], $keys[2]);
        self::assertSame(['per-call-option'], $keys[3]);
    }

    public function testNoKeyOnOtherOperationsEvenWhenAsked(): void
    {
        $client = $this->clientWith(['headers' => ['Idempotency-Key' => 'client-wide']], ...array_map(static fn() => self::json(201, self::sample('Contact')), range(1, 3)));
        $client->contacts->create(['email' => 'a@example.com']);
        $client->contacts->create(['email' => 'a@example.com'], ['idempotency_key' => 'ignored']);
        $client->contacts->create(['email' => 'a@example.com'], ['headers' => ['Idempotency-Key' => 'ignored']]);

        foreach ($this->http->requests as $request) {
            self::assertFalse($request->hasHeader('idempotency-key'));
        }
    }

    public function testOneAddressIsSentAsAList(): void
    {
        $client = $this->client(self::json(200, ['id' => 'em_1']), self::json(200, ['data' => [['id' => 'em_1'], ['id' => 'em_2']]]));
        $one = ['to' => 'amira@example.com', 'cc' => 'ops@example.com', 'bcc' => 'audit@example.com', 'reply_to' => 'support@acme.com'];
        $lists = ['to' => ['amira@example.com'], 'cc' => ['ops@example.com'], 'bcc' => ['audit@example.com'], 'reply_to' => ['support@acme.com']];

        $client->emails->send($one + self::SEND);
        self::assertSame($lists + self::SEND, $this->http->lastBody());

        $client->emails->batch([$one + self::SEND, ['to' => ['lee@example.com', 'kim@example.com']] + self::SEND]);
        self::assertSame([$lists + self::SEND, ['to' => ['lee@example.com', 'kim@example.com']] + self::SEND], $this->http->lastBody());
    }

    public function testExposesResponseHeaders(): void
    {
        $email = $this->client(self::sent())->emails->send(self::SEND);
        $response = $email->getLastResponse();

        self::assertNotNull($response);
        self::assertTrue($response->idempotentReplayed());
        self::assertSame(10, $response->rateLimitLimit());
        self::assertSame(9, $response->rateLimitRemaining());
        self::assertSame(1, $response->rateLimitReset());
        self::assertSame('true', $response->header('Idempotent-Replayed'));
        self::assertNull($response->requestId());
    }

    public function testRetriesA429AfterRetryAfterSeconds(): void
    {
        $client = $this->client(self::error(429, 'rate_limit_exceeded', 'Slow down.', ['retry-after' => '2']), self::list());
        $client->domains->list();

        self::assertCount(2, $this->http->requests);
        self::assertSame([2.0], $this->waits);
    }

    public function testRetriesAfterAnHttpDate(): void
    {
        $date = gmdate('D, d M Y H:i:s \G\M\T', time() + 5);
        $client = $this->client(self::error(503, 'internal_server_error', 'Busy.', ['retry-after' => $date]), self::list());
        $client->domains->list();

        self::assertCount(1, $this->waits);
        self::assertEqualsWithDelta(5.0, $this->waits[0], 1.0);
    }

    public function testDoesNotWaitForARetryAfterOverSixtySeconds(): void
    {
        $client = $this->client(self::error(429, 'rate_limit_exceeded', 'Slow down.', ['retry-after' => '61']), self::list());
        $error = self::thrown(static fn() => $client->domains->list());

        self::assertSame('rate_limit_exceeded', $error->getName());
        self::assertSame(429, $error->getStatusCode());
        self::assertSame('61', $error->getHeaders()['retry-after']);
        self::assertCount(1, $this->http->requests);
        self::assertSame([], $this->waits);
    }

    public function testBacksOffWithFullJitterWithoutRetryAfter(): void
    {
        $client = $this->clientWith(['maxRetries' => 5], ...array_fill(0, 5, self::error(500, 'internal_server_error')), ...[self::list()]);
        $client->domains->list();

        self::assertCount(6, $this->http->requests);
        foreach ([0.5, 1.0, 2.0, 4.0, 8.0] as $i => $ceiling) {
            self::assertGreaterThanOrEqual(0.0, $this->waits[$i]);
            self::assertLessThanOrEqual($ceiling, $this->waits[$i]);
        }
    }

    public function testBackoffIsCappedAtEightSeconds(): void
    {
        $http = (new \ReflectionProperty(\Isent\Resource\ApiResource::class, 'http'))->getValue($this->client()->emails);
        self::assertInstanceOf(Http::class, $http);
        for ($i = 0; $i < 50; ++$i) {
            self::assertLessThanOrEqual(8.0, $http->backoff(10));
        }
    }

    public function testStopsAfterMaxRetries(): void
    {
        $client = $this->client(...array_fill(0, 3, self::error(502, 'internal_server_error')));
        $error = self::thrown(static fn() => $client->domains->list());

        self::assertSame(502, $error->getStatusCode());
        self::assertCount(3, $this->http->requests);
        self::assertCount(2, $this->waits);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function notRetried(): iterable
    {
        foreach ([400, 401, 403, 404, 409, 413, 422, 501] as $status) {
            yield (string) $status => [$status];
        }
    }

    #[DataProvider('notRetried')]
    public function testDoesNotRetryOtherStatuses(int $status): void
    {
        $client = $this->client(self::error($status, 'validation_error'), self::list());
        $error = self::thrown(static fn() => $client->domains->list());

        self::assertSame($status, $error->getStatusCode());
        self::assertCount(1, $this->http->requests);
    }

    public function testDoesNotRetryAPostWithoutAnIdempotencyKey(): void
    {
        $client = $this->client(self::error(503, 'internal_server_error'), self::json(201, self::sample('Domain')));
        $error = self::thrown(static fn() => $client->domains->create(['name' => 'a.com']));

        self::assertSame(503, $error->getStatusCode());
        self::assertCount(1, $this->http->requests);
    }

    public function testRetriesAnIdempotentPostWithTheSameKey(): void
    {
        $client = $this->client(self::error(500, 'internal_server_error'), self::error(429, 'rate_limit_exceeded'), self::sent());
        $client->emails->send(self::SEND);

        self::assertCount(3, $this->http->requests);
        $keys = array_unique(array_map(static fn($r) => $r->getHeaderLine('idempotency-key'), $this->http->requests));
        self::assertCount(1, $keys);
        $bodies = array_unique(array_map(static fn($r) => (string) $r->getBody(), $this->http->requests));
        self::assertCount(1, $bodies, 'every attempt sends the full body');
    }

    public function testRetriesNetworkErrors(): void
    {
        $request = new Request('GET', 'https://api.test/v1/domains');
        $client = $this->client(new NetworkError('Connection refused', $request), self::list());
        $client->domains->list();

        self::assertCount(2, $this->http->requests);
        self::assertCount(1, $this->waits);
    }

    public function testReportsANetworkError(): void
    {
        $request = new Request('GET', 'https://api.test/v1/domains');
        $client = $this->clientWith(['maxRetries' => 0], new NetworkError('Connection refused', $request));
        $error = self::thrown(static fn() => $client->domains->list());

        self::assertInstanceOf(NetworkException::class, $error);
        self::assertSame(ErrorName::NETWORK_ERROR, $error->getName());
        self::assertNull($error->getStatusCode());
        self::assertNull($error->getRequestId());
        self::assertSame([], $error->getHeaders());
        self::assertStringContainsString('Connection refused', $error->getMessage());
    }

    public function testReportsATimeout(): void
    {
        $request = new Request('POST', 'https://api.test/v1/emails');
        $client = $this->clientWith(['maxRetries' => 0, 'timeout' => 2.5], new NetworkError('cURL error 28: Operation timed out after 2500 milliseconds', $request));
        $error = self::thrown(static fn() => $client->emails->send(self::SEND));

        self::assertSame(ErrorName::TIMEOUT, $error->getName());
        self::assertSame('No answer within 2.5 s.', $error->getMessage());
    }

    public function testATimeoutIsRetriedForIdempotentSends(): void
    {
        $request = new Request('POST', 'https://api.test/v1/emails');
        $client = $this->client(new NetworkError('Operation timed out', $request), self::sent());

        self::assertSame('em_1', $client->emails->send(self::SEND)->id);
        self::assertCount(2, $this->http->requests);
    }

    public function testNetworkErrorsOfNonIdempotentPostsAreNotRetried(): void
    {
        $request = new Request('POST', 'https://api.test/v1/contacts');
        $client = $this->client(new NetworkError('reset', $request));
        $error = self::thrown(static fn() => $client->contacts->create(['email' => 'a@example.com']));

        self::assertSame(ErrorName::NETWORK_ERROR, $error->getName());
        self::assertCount(1, $this->http->requests);
    }

    public function testAnApiErrorCarriesTheResponse(): void
    {
        $client = $this->client(self::json(422, ['statusCode' => 0, 'name' => 'invalid_from_address', 'message' => 'Verify the domain.'], ['x-request-id' => 'req_9', 'ratelimit-remaining' => '3']));
        $error = self::thrown(static fn() => $client->emails->send(self::SEND));

        self::assertInstanceOf(ApiException::class, $error);
        self::assertSame('invalid_from_address', $error->getName());
        self::assertSame('Verify the domain.', $error->getMessage());
        self::assertSame(422, $error->getStatusCode(), 'the HTTP status, not the body\'s');
        self::assertSame('req_9', $error->getRequestId());
        self::assertSame('3', $error->getHeaders()['ratelimit-remaining']);
    }

    public function testFallsBackToTheVercelId(): void
    {
        $client = $this->client(self::error(404, 'not_found', 'No.', ['x-vercel-id' => 'iad1::abc']));
        self::assertSame('iad1::abc', self::thrown(static fn() => $client->domains->get('dom_x'))->getRequestId());
    }

    public function testKeepsUnknownErrorNames(): void
    {
        $client = $this->client(self::error(400, 'some_future_error'));
        self::assertSame('some_future_error', self::thrown(static fn() => $client->domains->list())->getName());
    }

    public function testAnErrorWithoutABodyIsAnUnknownError(): void
    {
        $client = $this->clientWith(['maxRetries' => 0], new Response(502, [], '<html>Bad gateway</html>'));
        $error = self::thrown(static fn() => $client->domains->list());

        self::assertSame(ErrorName::UNKNOWN_ERROR, $error->getName());
        self::assertSame(502, $error->getStatusCode());
        self::assertSame('The API answered 502 Bad Gateway without an error body.', $error->getMessage());
    }

    public function testASuccessThatIsNotJsonIsAnUnknownError(): void
    {
        $client = $this->client(new Response(200, [], 'OK'));
        $error = self::thrown(static fn() => $client->domains->list());

        self::assertSame(ErrorName::UNKNOWN_ERROR, $error->getName());
        self::assertSame(200, $error->getStatusCode());
    }

    public function testAnUnexpectedShapeIsAnUnknownError(): void
    {
        $client = $this->client(self::json(200, ['object' => 'list']), self::json(200, 'just text'), new Response(200));
        $error = self::thrown(static fn() => $client->domains->list());
        self::assertSame(ErrorName::UNKNOWN_ERROR, $error->getName());
        self::assertStringContainsString('`has_more` is missing', $error->getMessage());

        $notAnObject = self::thrown(static fn() => $client->domains->get('d'));
        self::assertStringContainsString('without the expected JSON object', $notAnObject->getMessage());
        $empty = self::thrown(static fn() => $client->domains->get('d'));
        self::assertSame(ErrorName::UNKNOWN_ERROR, $empty->getName());
    }

    public function testThePerCallTimeoutIsValidated(): void
    {
        $client = $this->client();
        $this->expectException(\InvalidArgumentException::class);
        $client->domains->list(['timeout' => 0]);
    }

    public function testUnknownOptionsAreRejected(): void
    {
        $client = $this->client();
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown request option "idempotencyKey"');
        $client->emails->send(self::SEND, ['idempotencyKey' => 'x']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badOptions(): iterable
    {
        yield 'key' => [['idempotency_key' => 1], 'idempotency_key'];
        yield 'timeout' => [['timeout' => 'soon'], 'timeout'];
        yield 'headers' => [['headers' => 'x'], 'headers'];
        yield 'header value' => [['headers' => ['x-a' => 1]], 'x-a'];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('badOptions')]
    public function testBadOptionsAreRejected(array $options, string $mention): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($mention);
        Http::options($options);
    }

    public function testQueryValues(): void
    {
        $client = $this->client(self::list());
        // @phpstan-ignore argument.type
        $client->contacts->list(['search' => 'a&b=c', 'limit' => 5, 'after' => null, 'flag' => false]);

        self::assertSame('search=a%26b%3Dc&limit=5&flag=false', $this->http->last()->getUri()->getQuery());
    }

    public function testRejectsNonScalarQueryValues(): void
    {
        $client = $this->client(self::list());
        $this->expectException(\InvalidArgumentException::class);
        // @phpstan-ignore argument.type
        $client->contacts->list(['search' => ['a']]);
    }

    public function testRetryAfterParsing(): void
    {
        self::assertNull(Http::retryAfter(''));
        self::assertNull(Http::retryAfter('soon'));
        self::assertSame(1.5, Http::retryAfter('1.5'));
        self::assertSame(0.0, Http::retryAfter('-3'));
        self::assertSame(30.0, Http::retryAfter('Wed, 21 Oct 2015 07:28:30 GMT', 1445412480));
        self::assertSame(0.0, Http::retryAfter('Wed, 21 Oct 2015 07:28:00 GMT', 1445412480));
        self::assertNull(Http::retryAfter('Wed, 21 Oct 2015 07:28:30 PST'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function timeZones(): iterable
    {
        yield 'UTC' => ['UTC'];
        yield 'America/New_York' => ['America/New_York'];
        yield 'Asia/Tokyo' => ['Asia/Tokyo'];
        yield 'Pacific/Kiritimati' => ['Pacific/Kiritimati'];
    }

    #[DataProvider('timeZones')]
    public function testHttpDatesAreGmtInAnyTimeZone(string $zone): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set($zone);
        try {
            $now = 784111772; // Sun, 06 Nov 1994 08:49:32 GMT
            self::assertSame(5.0, Http::retryAfter('Sun, 06 Nov 1994 08:49:37 GMT', $now), 'IMF-fixdate');
            self::assertSame(5.0, Http::retryAfter('Sunday, 06-Nov-94 08:49:37 GMT', $now), 'RFC 850');
            self::assertSame(5.0, Http::retryAfter('Sun Nov  6 08:49:37 1994', $now), 'asctime');
            self::assertSame(0.0, Http::retryAfter('Sun, 06 Nov 1994 08:49:27 GMT', $now), 'in the past');

            $client = $this->clientWith(['maxRetries' => 1], self::error(503, 'internal_server_error', 'Busy', ['retry-after' => gmdate('D, d M Y H:i:s', time() + 5) . ' GMT']), self::list());
            $client->domains->list();
            self::assertCount(1, $this->waits);
            self::assertGreaterThan(3.0, $this->waits[0]);
            self::assertLessThanOrEqual(5.0, $this->waits[0]);
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testPathSegmentsAreEncoded(): void
    {
        self::assertSame('a%2Fb%20c', Http::segment('a/b c'));
        self::assertSame('amira+x@example.com', Http::segment('amira+x@example.com'));
        self::assertSame('...', Http::segment('...'));
        self::assertSame('..%2Fx', Http::segment('../x'));
    }

    /**
     * @return iterable<string, array{\Closure(Client): mixed}>
     */
    public static function dotIds(): iterable
    {
        yield 'empty' => [static fn(Client $c): mixed => $c->emails->get('')];
        yield 'dot' => [static fn(Client $c): mixed => $c->domains->delete('.')];
        yield 'dot dot' => [static fn(Client $c): mixed => $c->emails->get('..')];
        yield 'second id' => [static fn(Client $c): mixed => $c->webhooks->deliveries->replay('wh_1', '..')];
        yield 'address' => [static fn(Client $c): mixed => $c->suppressions->delete('..')];
    }

    /**
     * @param \Closure(Client): mixed $call
     */
    #[DataProvider('dotIds')]
    public function testEmptyAndDotIdsAreRefusedBeforeSending(\Closure $call): void
    {
        $client = $this->client();
        try {
            $call($client);
            self::fail('Expected an InvalidArgumentException.');
        } catch (\InvalidArgumentException $error) {
            self::assertStringContainsString('other than "." and ".."', $error->getMessage());
        }
        self::assertSame([], $this->http->requests);
    }

    public function testTheDefaultSleepWaits(): void
    {
        $factory = new \Nyholm\Psr7\Factory\Psr17Factory();
        $mock = new \Isent\Tests\Support\MockHttpClient(self::error(503, 'internal_server_error', 'x', ['retry-after' => '0.01']), self::list());
        $client = new Client('is_test_key', 'https://api.test/v1', httpClient: $mock, requestFactory: $factory, streamFactory: $factory);
        $started = microtime(true);
        $client->domains->list();

        self::assertGreaterThanOrEqual(0.009, microtime(true) - $started);
        self::assertCount(2, $mock->requests);
    }
}
