<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Exception\ErrorName;
use Isent\Exception\IsentException;
use Isent\Internal\Json;
use Isent\Tests\Support\Spec;
use Isent\Tests\Support\TestCase;
use Isent\Webhook\Event\ContactUpdatedEvent;
use Isent\Webhook\WebhookVerifier;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * PHP's JSON pitfalls, on the way out and on the way back.
 */
final class JsonTest extends TestCase
{
    private const SEND = ['from' => 'a@acme.com', 'to' => ['b@example.com'], 'subject' => 'Hi', 'text' => 'Hi'];

    private function sentJson(): string
    {
        return (string) $this->http->last()->getBody();
    }

    public function testPartialEventAcceptancePreservesStartedRuns(): void
    {
        $data = self::sample('EventAccepted');
        $data['runs'] = [self::sample('AutomationRun')];
        $data['limit_reached'] = true;
        $client = $this->client(self::json(202, $data));
        $event = $client->events->send(['event' => 'order.paid', 'contact_id' => 'con_1']);

        self::assertTrue($event->limitReached);
        self::assertCount(1, $event->runs);
    }

    public function testMapsWithListKeysAreObjects(): void
    {
        $client = $this->client(self::json(202, self::sample('EventAccepted')));
        // A PHP list where the API takes a map: what a caller can do with untyped data.
        // @phpstan-ignore argument.type
        $client->events->send(['event' => 'signed_up', 'email' => 'a@example.com', 'payload' => ['first', 'second']]);

        self::assertSame('{"event":"signed_up","email":"a@example.com","payload":{"0":"first","1":"second"}}', $this->sentJson());
    }

    /**
     * @return iterable<string, array{\Closure(\Isent\Client): mixed, string}>
     */
    public static function objects(): iterable
    {
        yield 'contact properties' => [
            // @phpstan-ignore argument.type (a list where the API takes a map)
            static fn(\Isent\Client $c) => $c->contacts->create(['email' => 'a@example.com', 'properties' => ['x', 'y'], 'topics' => [['id' => 'top_1', 'subscribed' => true]]]),
            '{"email":"a@example.com","properties":{"0":"x","1":"y"},"topics":[{"id":"top_1","subscribed":true}]}',
        ];
        yield 'empty and null values' => [
            // @phpstan-ignore argument.type (values the spec does not type: still sent as given)
            static fn(\Isent\Client $c) => $c->contacts->update('ct_1', ['properties' => ['plan' => null, 'nested' => ['a', 'b'], 'empty' => []]]),
            '{"properties":{"plan":null,"nested":["a","b"],"empty":[]}}',
        ];
        yield 'segment filter' => [
            static fn(\Isent\Client $c) => $c->segments->create(['name' => 'All', 'filter' => []]),
            '{"name":"All","filter":{}}',
        ];
        yield 'template and its variables' => [
            // @phpstan-ignore argument.type (a list where the API takes a map)
            static fn(\Isent\Client $c) => $c->emails->send(['from' => 'a@acme.com', 'to' => ['b@example.com'], 'template' => ['id' => 'tpl_1', 'variables' => ['one', 'two']], 'headers' => ['X-A' => '1'], 'tags' => [['name' => 'k', 'value' => 'v']]]),
            '{"from":"a@acme.com","to":["b@example.com"],"template":{"id":"tpl_1","variables":{"0":"one","1":"two"}},"headers":{"X-A":"1"},"tags":[{"name":"k","value":"v"}]}',
        ];
        yield 'batch items' => [
            static fn(\Isent\Client $c) => $c->emails->batch([self::SEND + ['headers' => []], ['template' => ['id' => 'tpl_1', 'variables' => []]] + self::SEND]),
            '[{"from":"a@acme.com","to":["b@example.com"],"subject":"Hi","text":"Hi","headers":{}},{"template":{"id":"tpl_1","variables":{}},"from":"a@acme.com","to":["b@example.com"],"subject":"Hi","text":"Hi"}]',
        ];
        yield 'stdClass and ArrayObject' => [
            // @phpstan-ignore argument.type (an ArrayObject for the map)
            static fn(\Isent\Client $c) => $c->events->send(['event' => 'e', 'email' => 'a@example.com', 'payload' => new \ArrayObject(['at' => new \DateTimeImmutable('2026-01-02 03:04:05', new \DateTimeZone('Asia/Tokyo')), 'meta' => new \stdClass()])]),
            '{"event":"e","email":"a@example.com","payload":{"at":"2026-01-01T18:04:05.000Z","meta":{}}}',
        ];
        yield 'empty update body' => [
            static fn(\Isent\Client $c) => $c->contacts->update('ct_1', []),
            '{}',
        ];
    }

    /**
     * @param \Closure(\Isent\Client): mixed $call
     */
    #[DataProvider('objects')]
    public function testSchemaObjectsAreAlwaysObjects(\Closure $call, string $json): void
    {
        $answer = new Response(200, ['content-type' => 'application/json'], '{}');
        $client = $this->client(static fn() => $answer);
        try {
            $call($client);
        } catch (IsentException) {
            // The answer does not matter here, only the request.
        }

        self::assertSame($json, $this->sentJson());
    }

    public function testFloatsKeepTheirShortestFormWhateverPhpIniSays(): void
    {
        $previous = ini_get('serialize_precision');
        ini_set('serialize_precision', '17');
        try {
            $client = $this->client(self::json(202, self::sample('EventAccepted')));
            $client->events->send(['event' => 'e', 'email' => 'a@example.com', 'payload' => ['price' => 0.1, 'total' => 1.0, 'big' => 1.5e300]]);

            self::assertStringContainsString('"payload":{"price":0.1,"total":1.0,"big":1.5e+300}', $this->sentJson());
            self::assertSame('17', ini_get('serialize_precision'), 'php.ini is left as it was');
        } finally {
            ini_set('serialize_precision', (string) $previous);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function notJson(): iterable
    {
        yield 'a field' => [['subject' => "caf\xE9"] + self::SEND, '`subject` is not valid UTF-8'];
        yield 'a nested field' => [['headers' => ['X-Note' => "\xFF"]] + self::SEND, '`headers.X-Note` is not valid UTF-8'];
        yield 'a key' => [['headers' => ["X-\xFF" => 'v']] + self::SEND, 'a key in `headers` is not valid UTF-8'];
        yield 'NAN' => [['tags' => [['name' => 'n', 'value' => NAN]]] + self::SEND, 'cannot be sent as JSON'];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('notJson')]
    public function testValuesThatCannotBeJsonAreNamed(array $params, string $message): void
    {
        $client = $this->client();
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        // @phpstan-ignore argument.type
        $client->emails->send($params);
    }

    public function testRawBytesAsAttachmentContentAreRefused(): void
    {
        $client = $this->client();
        try {
            $client->emails->send(self::SEND + ['attachments' => [['filename' => 'a.bin', 'content' => "\x00\xFF raw"]]]);
            self::fail('Expected invalid_attachment');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
            self::assertStringContainsString('Attachment::fromContent()', $error->getMessage());
        }
        $this->expectExceptionMessage('is not base64');
        $client->emails->send(self::SEND + ['attachments' => [\Isent\Attachment::fromBase64('not base64!', 'a.txt')]]);
    }

    public function testEmptyAndListShapedObjectsRoundTrip(): void
    {
        $contact = self::sample('Contact');
        $text = (string) json_encode(['properties' => new \stdClass(), 'extra' => ['0' => 'a'], 'list' => []] + $contact);
        $text = str_replace('"extra":["a"]', '"extra":{"0":"a"}', $text);
        $client = $this->client(new Response(200, ['content-type' => 'application/json'], $text));

        $result = $client->contacts->get('ct_1');

        self::assertSame([], $result->properties);
        self::assertSame([], $result->toArray()['properties']);
        self::assertSame(['a'], $result->toArray()['extra']);
        self::assertSame(json_decode($text, true), $result->toArray());
        self::assertJsonStringEqualsJsonString($text, (string) json_encode($result));
        self::assertStringContainsString('"properties":{}', (string) json_encode($result));
        self::assertStringContainsString('"extra":{"0":"a"}', (string) json_encode($result));
        self::assertStringContainsString('"list":[]', (string) json_encode($result));

        // Sent back, the map is still an object.
        $client = $this->client(self::json(200, $contact));
        $client->contacts->update('ct_1', ['properties' => $result->properties]);
        self::assertSame('{"properties":{}}', $this->sentJson());
    }

    public function testAMapWithListKeysInAnAnswerIsAMap(): void
    {
        $text = (string) json_encode(['properties' => ['0' => 'x', '1' => 'y']] + self::sample('Contact'), \JSON_FORCE_OBJECT);
        $client = $this->client(new Response(200, ['content-type' => 'application/json'], $text));

        $result = $client->contacts->get('ct_1');

        self::assertSame(['x', 'y'], $result->properties);
        self::assertStringContainsString('"properties":{"0":"x","1":"y"}', (string) json_encode($result));
    }

    public function testBigIntegersAreNeverRounded(): void
    {
        $text = (string) json_encode(self::sample('Segment'));
        $big = (string) preg_replace('/"contacts_count":\d+/', '"contacts_count":92233720368547758070', $text);
        $client = $this->client(new Response(200, ['content-type' => 'application/json'], $big), new Response(200, ['content-type' => 'application/json'], str_replace('"id"', '"huge":12345678901234567890123,"id"', $text)));

        try {
            $client->segments->get('seg_1');
            self::fail('Expected unknown_error');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::UNKNOWN_ERROR, $error->getName());
            self::assertStringContainsString('`contacts_count` is string; expected an integer', $error->getMessage());
        }

        $segment = $client->segments->get('seg_1');
        self::assertSame('12345678901234567890123', $segment->toArray()['huge'], 'kept as its digits, not a float');
    }

    public function testDecodeAndToPhp(): void
    {
        $tree = Json::decode('{"a":{},"b":{"0":1},"c":{"k":{}},"d":[{}],"e":[]}');
        self::assertIsArray($tree);
        self::assertSame('{"a":{},"b":{"0":1},"c":{"k":{}},"d":[{}],"e":[]}', json_encode($tree));
        self::assertSame(['a' => [], 'b' => [1], 'c' => ['k' => []], 'd' => [[]], 'e' => []], Json::toPhp($tree));
        self::assertNull(Json::fields([1, 2]));
        self::assertSame([], Json::fields([]));
    }

    public function testWebhookEventsKeepTheirJson(): void
    {
        $contact = ['properties' => new \stdClass()] + self::sample('Contact');
        $payload = (string) json_encode(['type' => 'contact.updated', 'created_at' => '2026-01-02T03:04:05.000Z', 'data' => $contact], \JSON_UNESCAPED_SLASHES);
        $verifier = new WebhookVerifier('whsec_' . base64_encode(str_repeat('k', 32)));
        $now = 1_800_000_000;

        $event = $verifier->verify($payload, $verifier->headers('msg_1', $now, $payload), $now);

        self::assertInstanceOf(ContactUpdatedEvent::class, $event);
        self::assertSame([], $event->data->properties);
        self::assertSame($payload, json_encode($event, \JSON_UNESCAPED_SLASHES));
        self::assertSame(Spec::arr(json_decode($payload, true)), $event->toArray());
    }
}
