<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\ApiResponse;
use Isent\Model\ApiKey;
use Isent\Model\ApiKeyCreated;
use Isent\Model\Collection;
use Isent\Model\Contact;
use Isent\Model\Domain;
use Isent\Model\EmailAttachment;
use Isent\Model\EmailDetail;
use Isent\Model\EmailTag;
use Isent\Model\Model;
use Isent\Model\Segment;
use Isent\Model\Template;
use Isent\Model\WebhookDelivery;
use Isent\Tests\Support\TestCase;

final class ModelTest extends TestCase
{
    public function testTypedFields(): void
    {
        $data = self::sample('EmailDetail');
        $data['events'] = [['type' => 'bounced', 'occurred_at' => '2026-01-02T03:04:05.000Z', 'data' => ['bounceType' => 'Permanent', 'smtp_response' => '550']]];
        $email = EmailDetail::fromArray($data);

        self::assertSame('text', $email->id);
        self::assertSame(['text'], $email->replyTo);
        self::assertInstanceOf(EmailTag::class, $email->tags[0]);
        self::assertInstanceOf(EmailAttachment::class, $email->attachments[0]);
        self::assertSame(7, $email->attachments[0]->size);
        self::assertSame(['bounceType' => 'Permanent', 'smtp_response' => '550'], $email->events[0]->data, 'event data keeps its keys');
        self::assertSame('2026-01-02T03:04:05.000Z', $email->events[0]->occurredAt);
    }

    public function testSentAttachmentMetadataKeepsMimeTypeWithOrWithoutContentId(): void
    {
        $data = ['filename' => 'logo.png', 'contentType' => 'image/png', 'size' => 42];
        self::assertNull((new EmailAttachment('logo.png', 'image/png', 42))->contentId);
        self::assertNull(EmailAttachment::fromArray($data)->contentId);

        $inline = EmailAttachment::fromArray($data + ['content_id' => 'logo@example.com']);
        self::assertSame('image/png', $inline->contentType);
        self::assertSame('logo@example.com', $inline->contentId);
        self::assertSame($data + ['content_id' => 'logo@example.com'], $inline->toArray());
    }

    public function testFreeFormMapsKeepTheirKeys(): void
    {
        $contact = Contact::fromArray(['properties' => ['plan_tier' => 'pro', 'signupSource' => 'ads', 'n' => null]] + self::sample('Contact'));
        self::assertSame(['plan_tier' => 'pro', 'signupSource' => 'ads', 'n' => null], $contact->properties);

        $delivery = WebhookDelivery::fromArray(['payload' => ['type' => 'email.sent', 'data' => ['email_id' => 'em_1']]] + self::sample('WebhookDelivery'));
        self::assertSame(['type' => 'email.sent', 'data' => ['email_id' => 'em_1']], $delivery->payload);

        $segment = Segment::fromArray(['filter' => null] + self::sample('Segment'));
        self::assertNull($segment->filter);
    }

    public function testIntegersMayArriveAsStrings(): void
    {
        $segment = Segment::fromArray(['contacts_count' => '42'] + self::sample('Segment'));
        self::assertSame(42, $segment->contactsCount);
        self::assertSame(5, Segment::fromArray(['contacts_count' => 5.0] + self::sample('Segment'))->contactsCount);
    }

    public function testOptionalAndNullableFields(): void
    {
        $data = self::sample('Domain');
        unset($data['records']);
        $data['dns_provider'] = null;
        $domain = Domain::fromArray($data);

        self::assertNull($domain->records);
        self::assertNull($domain->dnsProvider);
    }

    public function testApiKeysCarryTheirExpiryAndParent(): void
    {
        $key = ApiKey::fromArray(['expires_at' => '2027-01-01T00:00:00.000Z', 'parent_key_id' => 'key_parent'] + self::sample('ApiKey'));
        self::assertSame('2027-01-01T00:00:00.000Z', $key->expiresAt);
        self::assertSame('key_parent', $key->parentKeyId);

        $created = ApiKeyCreated::fromArray(['expires_at' => null, 'parent_key_id' => null] + self::sample('ApiKeyCreated'));
        self::assertNull($created->expiresAt);
        self::assertNull($created->parentKeyId);
    }

    public function testTemplatesCarryPreviewTextEditorAndRequiredVariables(): void
    {
        $data = [
            'preview_text' => 'Thanks for your order',
            'editor' => 'html',
            'variables' => [
                ['key' => 'order_url', 'type' => 'url', 'required' => true],
                ['key' => 'ordered_on', 'type' => 'date', 'required' => false, 'fallback' => 'today'],
                ['key' => 'first_name', 'type' => 'string'],
            ],
        ] + self::sample('Template');
        $template = Template::fromArray($data);

        self::assertSame('Thanks for your order', $template->previewText);
        self::assertSame('html', $template->editor);
        self::assertSame(['url', 'date', 'string'], array_map(static fn($v) => $v->type, $template->variables));
        self::assertSame([true, false, null], array_map(static fn($v) => $v->required, $template->variables));
        self::assertNull(Template::fromArray(['preview_text' => null] + $data)->previewText);
    }

    public function testToArrayKeepsUnknownFields(): void
    {
        $data = ['future_field' => ['a' => 1]] + self::sample('Segment');
        self::assertSame($data, Segment::fromArray($data)->toArray());
        self::assertSame($data, Segment::fromArray($data)->jsonSerialize());
        self::assertSame(json_encode($data), json_encode(Segment::fromArray($data)));
    }

    public function testAnObjectBuiltInCodeHasAWireShape(): void
    {
        $tag = new EmailTag('category', 'welcome');
        self::assertSame(['name' => 'category', 'value' => 'welcome'], $tag->toArray());

        $list = new Collection('list', false, [$tag]);
        self::assertSame(['object' => 'list', 'has_more' => false, 'data' => [['name' => 'category', 'value' => 'welcome']]], $list->toArray());
        self::assertNull($tag->getLastResponse());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badData(): iterable
    {
        yield 'missing' => [['name' => 'a'], 'EmailTag: `value` is missing; expected a string.'];
        yield 'null' => [['name' => 'a', 'value' => null], 'EmailTag: `value` is null; expected a string.'];
        yield 'wrong type' => [['name' => 'a', 'value' => 3], 'EmailTag: `value` is int; expected a string.'];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('badData')]
    public function testMissingOrWrongFields(array $data, string $message): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($message);
        EmailTag::fromArray($data);
    }

    /**
     * @return iterable<string, array{class-string<Model>, string, string, mixed, string}>
     */
    public static function wrongTypes(): iterable
    {
        yield 'int' => [Segment::class, 'Segment', 'contacts_count', 'many', 'expected an integer'];
        yield 'bool' => [Contact::class, 'Contact', 'unsubscribed', 'yes', 'expected a boolean'];
        yield 'strings' => [EmailDetail::class, 'EmailDetail', 'to', 'a@b.c', 'expected a list of strings'];
        yield 'string items' => [EmailDetail::class, 'EmailDetail', 'to', [1], 'expected a list of strings'];
        yield 'map' => [Contact::class, 'Contact', 'properties', ['a', 'b'], 'expected an object'];
        yield 'list' => [EmailDetail::class, 'EmailDetail', 'tags', 'x', 'expected a list'];
        yield 'list items' => [EmailDetail::class, 'EmailDetail', 'tags', ['x'], 'expected a list of objects'];
    }

    /**
     * @param class-string<Model> $class
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrongTypes')]
    public function testWrongTypes(string $class, string $schema, string $key, mixed $value, string $message): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($message);
        $class::fromArray([$key => $value] + self::sample($schema));
    }

    public function testApiResponse(): void
    {
        $response = new ApiResponse(200, ['x-request-id' => 'req_1', 'ratelimit-limit' => 'many']);
        self::assertSame('req_1', $response->requestId());
        self::assertNull($response->rateLimitLimit());
        self::assertFalse($response->idempotentReplayed());
        self::assertNull($response->header('missing'));

        $tag = (new EmailTag('a', 'b'))->withLastResponse($response);
        self::assertSame($response, $tag->getLastResponse());
    }
}
