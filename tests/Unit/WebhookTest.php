<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Exception\WebhookVerificationException;
use Isent\Model\Contact;
use Isent\Model\Domain;
use Isent\Tests\Support\Spec;
use Isent\Tests\Support\TestCase;
use Isent\Webhook\Event;
use Isent\Webhook\WebhookVerifier;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    /**
     * The shared Standard Webhooks vectors, tests/Contract/webhook-vectors.json.
     *
     * @return iterable<string, array{array<string, mixed>, string, int}>
     */
    public static function vectors(): iterable
    {
        $vectors = Spec::json('tests/Contract/webhook-vectors.json');
        foreach (Spec::list($vectors['cases']) as $case) {
            $case = Spec::arr($case);
            yield Spec::str($case['name']) => [$case, Spec::str($vectors['secret']), Spec::int($vectors['tolerance'])];
        }
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('vectors')]
    public function testSharedVectors(array $case, string $secret, int $tolerance): void
    {
        $verifier = new WebhookVerifier($secret, $tolerance);
        /** @var array<string, string> $headers */
        $headers = $case['headers'];
        $payload = Spec::str($case['payload']);
        try {
            $event = $verifier->verify($payload, $headers, Spec::int($case['now']));
            self::assertSame('valid', $case['expect']);
            self::assertSame(json_decode($payload, true), $event->toArray());
            self::assertInstanceOf(Event\WebhookEvent::TYPES[$event->type], $event);
        } catch (WebhookVerificationException $error) {
            self::assertSame($case['expect'], $error->getReason());
        }
    }

    public function testVectorsCoverEveryReasonTheyList(): void
    {
        $reasons = array_unique(array_map(static fn(array $c): string => Spec::str($c[0]['expect']), iterator_to_array(self::vectors())));
        self::assertContains('valid', $reasons);
        self::assertContains('invalid_signature', $reasons);
    }

    /**
     * Every event type in the spec's `webhooks`, from a full example of its schema.
     *
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function events(): iterable
    {
        foreach (array_keys(Spec::arr(Spec::document()['webhooks'])) as $type) {
            $post = Spec::arr(Spec::arr(Spec::arr(Spec::document()['webhooks'])[$type])['post']);
            $schema = Spec::arr(Spec::arr(Spec::arr(Spec::arr($post['requestBody'])['content'])['application/json'])['schema']);
            yield $type => [(string) $type, Spec::arr(Spec::sample($schema))];
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('events')]
    public function testEveryEventIsTyped(string $type, array $payload): void
    {
        $verifier = new WebhookVerifier(self::SECRET);
        $body = json_encode($payload, \JSON_THROW_ON_ERROR);
        $event = $verifier->verify($body, $verifier->headers('msg_1', time(), $body));

        self::assertSame(Event\WebhookEvent::TYPES[$type], $event::class);
        self::assertSame($type, $event->type);
        self::assertSame('2026-01-02T03:04:05.000Z', $event->createdAt);
        self::assertSame($payload, $event->toArray());
    }

    public function testTypedData(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);
        $payload = '{"type":"email.bounced","created_at":"2026-01-01T00:00:00Z","data":{"email_id":"em_1","from":"a@acme.com","to":["b@example.com"],"subject":"Hi","tags":[{"name":"k","value":"v"}],"broadcast_id":null,"created_at":"2026-01-01T00:00:00Z","event":{"bounceType":"Permanent","bounceSubType":"NoEmail","recipients":["b@example.com"],"diagnostic":"550 5.1.1"}}}';
        $event = $verifier->verify($payload, $verifier->headers('msg_1', 1_800_000_000, $payload), 1_800_000_000);

        self::assertInstanceOf(Event\EmailBouncedEvent::class, $event);
        self::assertSame('em_1', $event->data->emailId);
        self::assertNull($event->data->broadcastId);
        self::assertSame('k', $event->data->tags[0]->name);
        self::assertSame('Permanent', $event->data->event->bounceType);
        self::assertSame('550 5.1.1', $event->data->event->diagnostic);

        $payload = '{"type":"contact.updated","created_at":"2026-01-01T00:00:00Z","data":' . json_encode(self::sample('Contact')) . '}';
        $event = $verifier->verify($payload, $verifier->headers('msg_2', 1_800_000_000, $payload), 1_800_000_000);
        self::assertInstanceOf(Event\ContactUpdatedEvent::class, $event);
        self::assertInstanceOf(Contact::class, $event->data);
        self::assertSame(['snake_key' => 'a', 'camelKey' => 2], $event->data->properties, 'contact properties keep their keys');

        $payload = '{"type":"domain.deleted","created_at":"2026-01-01T00:00:00Z","data":' . json_encode(self::sample('Domain')) . '}';
        $event = $verifier->verify($payload, $verifier->headers('msg_3', 1_800_000_000, $payload), 1_800_000_000);
        self::assertInstanceOf(Event\DomainDeletedEvent::class, $event);
        self::assertInstanceOf(Domain::class, $event->data);
    }

    public function testAnUnknownTypeIsKept(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);
        $payload = '{"type":"inbox.created","created_at":"2026-01-01T00:00:00Z","data":{"inbox_id":"in_1"}}';
        $event = $verifier->verify($payload, $verifier->headers('msg_1', 100, $payload), 100);

        self::assertInstanceOf(Event\UnknownWebhookEvent::class, $event);
        self::assertSame('inbox.created', $event->type);
        self::assertSame(['inbox_id' => 'in_1'], $event->data);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badPayloads(): iterable
    {
        yield 'not json' => ['{nope', 'The payload is not JSON.'];
        yield 'no type' => ['{"data":{}}', 'The payload is not an event'];
        yield 'a list' => ['[1,2]', 'The payload is not an event'];
        yield 'wrong shape' => ['{"type":"email.sent","created_at":"x","data":{"email_id":1}}', 'does not match its event type'];
    }

    #[DataProvider('badPayloads')]
    public function testInvalidPayloads(string $payload, string $message): void
    {
        $verifier = new WebhookVerifier(self::SECRET);
        try {
            $verifier->verify($payload, $verifier->headers('msg_1', 100, $payload), 100);
            self::fail('Expected an error.');
        } catch (WebhookVerificationException $error) {
            self::assertSame(WebhookVerificationException::INVALID_PAYLOAD, $error->getReason());
            self::assertSame('invalid_payload', $error->getName());
            self::assertStringContainsString($message, $error->getMessage());
        }
    }

    public function testHeadersInAnyCaseAndAsLists(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);
        $payload = '{"type":"email.sent","created_at":"t","data":{"email_id":"em_1","from":"a","to":[],"subject":"s","tags":[],"broadcast_id":null,"created_at":"t"}}';
        $signed = $verifier->headers('msg_1', 100, $payload);
        $headers = [
            'Webhook-Id' => [$signed['webhook-id']],
            'WEBHOOK-TIMESTAMP' => [$signed['webhook-timestamp']],
            'webhook-signature' => ['v1,bm90IGl0', $signed['webhook-signature']],
            'content-type' => 'application/json',
        ];

        self::assertInstanceOf(Event\EmailSentEvent::class, $verifier->verify($payload, $headers, 100));

        try {
            $verifier->verify($payload, [...$signed, 'webhook-id' => ['msg_', '1']], 100);
            self::fail('Expected duplicate webhook-id to be rejected');
        } catch (WebhookVerificationException $error) {
            self::assertSame(WebhookVerificationException::INVALID_SIGNATURE, $error->getReason());
        }

        try {
            $verifier->verify($payload, [...$signed, 'webhook-timestamp' => ['100', '100']], 100);
            self::fail('Expected duplicate webhook-timestamp to be rejected');
        } catch (WebhookVerificationException $error) {
            self::assertSame(WebhookVerificationException::INVALID_TIMESTAMP, $error->getReason());
        }

        try {
            $verifier->verify($payload, [...$signed, 'webhook-id' => 'msg_1, msg_2'], 100);
            self::fail('Expected coalesced webhook-id to be rejected');
        } catch (WebhookVerificationException $error) {
            self::assertSame(WebhookVerificationException::INVALID_SIGNATURE, $error->getReason());
        }

        $coalescedSig = [...$signed, 'webhook-signature' => 'v1,AAAA, ' . $signed['webhook-signature']];
        self::assertInstanceOf(Event\EmailSentEvent::class, $verifier->verify($payload, $coalescedSig, 100));
    }

    public function testVerifiesAPsr7Request(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);
        $payload = '{"type":"x.y","created_at":"t","data":{}}';
        $request = new ServerRequest('POST', '/hooks', $verifier->headers('msg_1', time(), $payload), $payload);
        $request->getBody()->getContents();

        self::assertSame('x.y', $verifier->verifyRequest($request)->type);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function badHeaders(): iterable
    {
        yield 'no id' => [['webhook-timestamp' => '100', 'webhook-signature' => 'v1,x'], 'missing_headers'];
        yield 'empty id' => [['webhook-id' => '', 'webhook-timestamp' => '100', 'webhook-signature' => 'v1,x'], 'missing_headers'];
        yield 'not seconds' => [['webhook-id' => 'm', 'webhook-timestamp' => '2026-01-01', 'webhook-signature' => 'v1,x'], 'invalid_timestamp'];
        yield 'malformed signatures' => [['webhook-id' => 'm', 'webhook-timestamp' => '100', 'webhook-signature' => 'v1 v1, v1,%%% nonsense'], 'invalid_signature'];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('badHeaders')]
    public function testBadHeaders(array $headers, string $reason): void
    {
        $this->expectException(WebhookVerificationException::class);
        try {
            (new WebhookVerifier(self::SECRET))->verify('{}', $headers, 100);
        } catch (WebhookVerificationException $error) {
            self::assertSame($reason, $error->getReason());

            throw $error;
        }
    }

    public function testTheToleranceIsConfigurable(): void
    {
        $verifier = new WebhookVerifier(self::SECRET, 10);
        $payload = '{"type":"x.y","created_at":"t","data":{}}';
        $headers = $verifier->headers('msg_1', 1000, $payload);

        self::assertSame('x.y', $verifier->verify($payload, $headers, 1010)->type);
        $this->expectExceptionMessage('The webhook is 11 s old; the tolerance is 10 s.');
        $verifier->verify($payload, $headers, 1011);
    }

    public function testAnInvalidSecret(): void
    {
        foreach (['whsec_', 'whsec_!!!', ''] as $secret) {
            try {
                new WebhookVerifier($secret);
                self::fail('Expected an error for ' . $secret);
            } catch (WebhookVerificationException $error) {
                self::assertSame(WebhookVerificationException::INVALID_SECRET, $error->getReason());
            }
        }
        self::assertInstanceOf(WebhookVerifier::class, new WebhookVerifier('MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw'), 'the prefix is optional');
    }

    public function testSignMatchesTheVectors(): void
    {
        $vectors = Spec::json('tests/Contract/webhook-vectors.json');
        $case = Spec::arr(Spec::list($vectors['cases'])[0]);
        $headers = Spec::arr($case['headers']);
        $verifier = new WebhookVerifier(Spec::str($vectors['secret']));

        self::assertSame($headers['webhook-signature'], $verifier->sign(Spec::str($headers['webhook-id']), Spec::int($headers['webhook-timestamp']), Spec::str($case['payload'])));
    }

    public function testTheClientVerifiesToo(): void
    {
        $verifier = new WebhookVerifier(self::SECRET);
        $payload = '{"type":"x.y","created_at":"t","data":{}}';

        self::assertSame('x.y', $this->client()->webhooks->verify($payload, $verifier->headers('msg_1', time(), $payload), self::SECRET)->type);
    }
}
