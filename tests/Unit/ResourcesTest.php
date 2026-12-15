<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Client;
use Isent\Model;
use Isent\Model\Collection;
use Isent\Tests\Support\Spec;
use Isent\Tests\Support\TestCase;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every operation: the method, path, query and body sent, and the typed object or raw bytes returned.
 */
final class ResourcesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, \Closure(Client): mixed, string, string, mixed, string, class-string|null}>
     */
    public static function operations(): iterable
    {
        // operationId => [call, method, path (with query), body, response schema, class]
        $email = ['from' => 'Acme <hello@mail.acme.com>', 'to' => ['amira@example.com'], 'subject' => 'Hi', 'html' => '<p>Hi</p>'];
        $sandbox = $email + ['event' => 'email.bounced', 'variables' => ['firstName' => 'Amira']];

        yield 'emails.send' => ['emails.send', static fn(Client $c) => $c->emails->send($email), 'POST', '/emails', $email, 'SendEmailResponse', Model\SendEmailResponse::class];
        yield 'emails.simulate' => ['emails.simulate', static fn(Client $c) => $c->emails->simulate($sandbox), 'POST', '/sandbox/emails', $sandbox, 'SandboxEmail', Model\SandboxEmail::class];
        yield 'emails.batch' => ['emails.batch', static fn(Client $c) => $c->emails->batch([$email, $email]), 'POST', '/emails/batch', [$email, $email], 'SendBatchResponse', Model\SendBatchResponse::class];
        yield 'emails.list' => ['emails.list', static fn(Client $c) => $c->emails->list(['limit' => 10, 'after' => 'em_1']), 'GET', '/emails?limit=10&after=em_1', null, 'EmailList', Model\Email::class];
        yield 'emails.get' => ['emails.get', static fn(Client $c) => $c->emails->get('em_1'), 'GET', '/emails/em_1', null, 'EmailDetail', Model\EmailDetail::class];
        yield 'emails.update' => ['emails.update', static fn(Client $c) => $c->emails->update('em_1', ['scheduled_at' => 'in 1 hour']), 'PATCH', '/emails/em_1', ['scheduled_at' => 'in 1 hour'], 'Email', Model\Email::class];
        yield 'emails.cancel' => ['emails.cancel', static fn(Client $c) => $c->emails->cancel('em_1'), 'POST', '/emails/em_1/cancel', null, 'Email', Model\Email::class];

        yield 'receivedEmails.list' => ['receivedEmails.list', static fn(Client $c) => $c->receivedEmails->list(['limit' => 2, 'after' => 'em_1', 'recipient' => 'support+orders@example.com', 'domain_id' => 'dom_1', 'query' => 'order #2']), 'GET', '/received-emails?limit=2&after=em_1&recipient=support%2Borders%40example.com&domain_id=dom_1&query=order%20%232', null, 'ReceivedEmailList', Model\ReceivedEmail::class];
        yield 'receivedEmails.get' => ['receivedEmails.get', static fn(Client $c) => $c->receivedEmails->get('em/2'), 'GET', '/received-emails/em%2F2', null, 'ReceivedEmailDetail', Model\ReceivedEmailDetail::class];
        yield 'receivedEmails.attachments.download' => ['receivedEmails.attachments.download', static fn(Client $c) => $c->receivedEmails->attachments->download('em/2', 'att/1?#'), 'GET', '/received-emails/em%2F2/attachments/att%2F1%3F%23', null, 'AttachmentDownload', null];

        yield 'domains.list' => ['domains.list', static fn(Client $c) => $c->domains->list(), 'GET', '/domains', null, 'DomainList', Model\Domain::class];
        yield 'domains.create' => ['domains.create', static fn(Client $c) => $c->domains->create(['name' => 'mail.acme.com', 'region' => 'us-east-1', 'open_tracking' => true, 'tls' => 'opportunistic']), 'POST', '/domains', ['name' => 'mail.acme.com', 'region' => 'us-east-1', 'open_tracking' => true, 'tls' => 'opportunistic'], 'Domain', Model\Domain::class];
        yield 'domains.get' => ['domains.get', static fn(Client $c) => $c->domains->get('dom_1'), 'GET', '/domains/dom_1', null, 'Domain', Model\Domain::class];
        yield 'domains.update' => ['domains.update', static fn(Client $c) => $c->domains->update('dom_1', ['tls' => 'enforced', 'tracking_subdomain' => null, 'dedicated_ip_id' => null]), 'PATCH', '/domains/dom_1', ['tls' => 'enforced', 'tracking_subdomain' => null, 'dedicated_ip_id' => null], 'Domain', Model\Domain::class];
        yield 'domains.delete' => ['domains.delete', static fn(Client $c) => $c->domains->delete('dom_1'), 'DELETE', '/domains/dom_1', null, 'DeletedObject', Model\DeletedObject::class];
        yield 'domains.verify' => ['domains.verify', static fn(Client $c) => $c->domains->verify('dom_1'), 'POST', '/domains/dom_1/verify', null, 'Domain', Model\Domain::class];

        yield 'apiKeys.list' => ['apiKeys.list', static fn(Client $c) => $c->apiKeys->list(), 'GET', '/api-keys', null, 'ApiKeyList', Model\ApiKey::class];
        yield 'apiKeys.create' => ['apiKeys.create', static fn(Client $c) => $c->apiKeys->create(['name' => 'CI', 'permission' => 'sending_access']), 'POST', '/api-keys', ['name' => 'CI', 'permission' => 'sending_access'], 'ApiKeyCreated', Model\ApiKeyCreated::class];
        yield 'apiKeys.delete' => ['apiKeys.delete', static fn(Client $c) => $c->apiKeys->delete('key_1'), 'DELETE', '/api-keys/key_1', null, 'DeletedObject', Model\DeletedObject::class];

        yield 'contacts.list' => ['contacts.list', static fn(Client $c) => $c->contacts->list(['search' => 'ami ra', 'segment_id' => 'seg_1', 'limit' => 5]), 'GET', '/contacts?search=ami%20ra&segment_id=seg_1&limit=5', null, 'ContactList', Model\Contact::class];
        yield 'contacts.create' => ['contacts.create', static fn(Client $c) => $c->contacts->create(['email' => 'amira@example.com', 'properties' => ['plan_tier' => 'pro', 'signupSource' => 'ads']]), 'POST', '/contacts', ['email' => 'amira@example.com', 'properties' => ['plan_tier' => 'pro', 'signupSource' => 'ads']], 'Contact', Model\Contact::class];
        yield 'contacts.get' => ['contacts.get', static fn(Client $c) => $c->contacts->get('amira+news@example.com'), 'GET', '/contacts/amira+news@example.com', null, 'Contact', Model\Contact::class];
        yield 'contacts.update' => ['contacts.update', static fn(Client $c) => $c->contacts->update('con_1', ['first_name' => null, 'unsubscribed' => false]), 'PATCH', '/contacts/con_1', ['first_name' => null, 'unsubscribed' => false], 'Contact', Model\Contact::class];
        yield 'contacts.delete' => ['contacts.delete', static fn(Client $c) => $c->contacts->delete('con_1'), 'DELETE', '/contacts/con_1', null, 'DeletedObject', Model\DeletedObject::class];
        yield 'contacts.topics.list' => ['contacts.topics.list', static fn(Client $c) => $c->contacts->topics->list('con_1'), 'GET', '/contacts/con_1/topics', null, 'ContactTopicList', Model\ContactTopic::class];
        yield 'contacts.topics.update' => ['contacts.topics.update', static fn(Client $c) => $c->contacts->topics->update('con_1', [['id' => 'top_1', 'subscribed' => true]]), 'PATCH', '/contacts/con_1/topics', [['id' => 'top_1', 'subscribed' => true]], 'ContactTopicList', Model\ContactTopic::class];

        yield 'segments.list' => ['segments.list', static fn(Client $c) => $c->segments->list(), 'GET', '/segments', null, 'SegmentList', Model\Segment::class];
        yield 'segments.create' => ['segments.create', static fn(Client $c) => $c->segments->create(['name' => 'Pro', 'filter' => ['plan_tier' => 'pro']]), 'POST', '/segments', ['name' => 'Pro', 'filter' => ['plan_tier' => 'pro']], 'Segment', Model\Segment::class];
        yield 'segments.get' => ['segments.get', static fn(Client $c) => $c->segments->get('seg_1'), 'GET', '/segments/seg_1', null, 'Segment', Model\Segment::class];
        yield 'segments.update' => ['segments.update', static fn(Client $c) => $c->segments->update('seg_1', ['filter' => null]), 'PATCH', '/segments/seg_1', ['filter' => null], 'Segment', Model\Segment::class];
        yield 'segments.delete' => ['segments.delete', static fn(Client $c) => $c->segments->delete('seg_1'), 'DELETE', '/segments/seg_1', null, 'DeletedObject', Model\DeletedObject::class];
        yield 'segments.contacts.add' => ['segments.contacts.add', static fn(Client $c) => $c->segments->contacts->add('seg_1', ['emails' => ['amira@example.com']]), 'POST', '/segments/seg_1/contacts', ['emails' => ['amira@example.com']], 'SegmentContactsAdded', Model\SegmentContactsAdded::class];
        yield 'segments.contacts.remove' => ['segments.contacts.remove', static fn(Client $c) => $c->segments->contacts->remove('seg_1', 'con_1'), 'DELETE', '/segments/seg_1/contacts/con_1', null, 'SegmentContactRemoved', Model\SegmentContactRemoved::class];

        yield 'topics.list' => ['topics.list', static fn(Client $c) => $c->topics->list(), 'GET', '/topics', null, 'TopicList', Model\Topic::class];
        yield 'topics.create' => ['topics.create', static fn(Client $c) => $c->topics->create(['name' => 'News', 'default_subscription' => 'opt_in']), 'POST', '/topics', ['name' => 'News', 'default_subscription' => 'opt_in'], 'Topic', Model\Topic::class];
        yield 'topics.get' => ['topics.get', static fn(Client $c) => $c->topics->get('top_1'), 'GET', '/topics/top_1', null, 'Topic', Model\Topic::class];
        yield 'topics.update' => ['topics.update', static fn(Client $c) => $c->topics->update('top_1', ['description' => null]), 'PATCH', '/topics/top_1', ['description' => null], 'Topic', Model\Topic::class];
        yield 'topics.delete' => ['topics.delete', static fn(Client $c) => $c->topics->delete('top_1'), 'DELETE', '/topics/top_1', null, 'DeletedObject', Model\DeletedObject::class];

        yield 'broadcasts.list' => ['broadcasts.list', static fn(Client $c) => $c->broadcasts->list(['limit' => 3]), 'GET', '/broadcasts?limit=3', null, 'BroadcastList', Model\Broadcast::class];
        yield 'broadcasts.create' => ['broadcasts.create', static fn(Client $c) => $c->broadcasts->create(['name' => 'March', 'segment_id' => null]), 'POST', '/broadcasts', ['name' => 'March', 'segment_id' => null], 'Broadcast', Model\Broadcast::class];
        yield 'broadcasts.get' => ['broadcasts.get', static fn(Client $c) => $c->broadcasts->get('bc_1'), 'GET', '/broadcasts/bc_1', null, 'Broadcast', Model\Broadcast::class];
        yield 'broadcasts.update' => ['broadcasts.update', static fn(Client $c) => $c->broadcasts->update('bc_1', ['subject' => 'News', 'from' => null]), 'PATCH', '/broadcasts/bc_1', ['subject' => 'News', 'from' => null], 'Broadcast', Model\Broadcast::class];
        yield 'broadcasts.delete' => ['broadcasts.delete', static fn(Client $c) => $c->broadcasts->delete('bc_1'), 'DELETE', '/broadcasts/bc_1', null, 'DeletedObject', Model\DeletedObject::class];
        yield 'broadcasts.send' => ['broadcasts.send', static fn(Client $c) => $c->broadcasts->send('bc_1'), 'POST', '/broadcasts/bc_1/send', [], 'Broadcast', Model\Broadcast::class];
        yield 'broadcasts.cancel' => ['broadcasts.cancel', static fn(Client $c) => $c->broadcasts->cancel('bc_1'), 'POST', '/broadcasts/bc_1/cancel', null, 'Broadcast', Model\Broadcast::class];

        yield 'templates.list' => ['templates.list', static fn(Client $c) => $c->templates->list(), 'GET', '/templates', null, 'TemplateList', Model\Template::class];
        $template = ['name' => 'Welcome', 'preview_text' => 'Hi there', 'variables' => [['key' => 'first_name', 'type' => 'string'], ['key' => 'link', 'type' => 'url', 'required' => true], ['key' => 'on', 'type' => 'date', 'required' => false]]];
        yield 'templates.create' => ['templates.create', static fn(Client $c) => $c->templates->create($template), 'POST', '/templates', $template, 'Template', Model\Template::class];
        yield 'templates.get' => ['templates.get', static fn(Client $c) => $c->templates->get('welcome'), 'GET', '/templates/welcome', null, 'Template', Model\Template::class];
        yield 'templates.update' => ['templates.update', static fn(Client $c) => $c->templates->update('welcome', ['alias' => null, 'preview_text' => null]), 'PATCH', '/templates/welcome', ['alias' => null, 'preview_text' => null], 'Template', Model\Template::class];
        yield 'templates.delete' => ['templates.delete', static fn(Client $c) => $c->templates->delete('welcome'), 'DELETE', '/templates/welcome', null, 'DeletedObject', Model\DeletedObject::class];
        yield 'templates.publish' => ['templates.publish', static fn(Client $c) => $c->templates->publish('welcome'), 'POST', '/templates/welcome/publish', null, 'Template', Model\Template::class];

        yield 'events.send' => ['events.send', static fn(Client $c) => $c->events->send(['event' => 'order.paid', 'email' => 'amira@example.com', 'payload' => ['order_id' => 'o_1']]), 'POST', '/events', ['event' => 'order.paid', 'email' => 'amira@example.com', 'payload' => ['order_id' => 'o_1']], 'EventAccepted', Model\EventAccepted::class];

        yield 'webhooks.list' => ['webhooks.list', static fn(Client $c) => $c->webhooks->list(), 'GET', '/webhooks', null, 'WebhookList', Model\Webhook::class];
        yield 'webhooks.create' => ['webhooks.create', static fn(Client $c) => $c->webhooks->create(['url' => 'https://acme.com/hooks', 'events' => ['email.delivered']]), 'POST', '/webhooks', ['url' => 'https://acme.com/hooks', 'events' => ['email.delivered']], 'WebhookWithSecret', Model\WebhookWithSecret::class];
        yield 'webhooks.get' => ['webhooks.get', static fn(Client $c) => $c->webhooks->get('wh_1'), 'GET', '/webhooks/wh_1', null, 'Webhook', Model\Webhook::class];
        yield 'webhooks.update' => ['webhooks.update', static fn(Client $c) => $c->webhooks->update('wh_1', ['status' => 'disabled', 'description' => null]), 'PATCH', '/webhooks/wh_1', ['status' => 'disabled', 'description' => null], 'Webhook', Model\Webhook::class];
        yield 'webhooks.delete' => ['webhooks.delete', static fn(Client $c) => $c->webhooks->delete('wh_1'), 'DELETE', '/webhooks/wh_1', null, 'DeletedObject', Model\DeletedObject::class];
        yield 'webhooks.rotateSecret' => ['webhooks.rotateSecret', static fn(Client $c) => $c->webhooks->rotateSecret('wh_1'), 'POST', '/webhooks/wh_1/rotate-secret', null, 'WebhookWithSecret', Model\WebhookWithSecret::class];
        yield 'webhooks.test' => ['webhooks.test', static fn(Client $c) => $c->webhooks->test('wh_1', ['event' => 'email.sent']), 'POST', '/webhooks/wh_1/test', ['event' => 'email.sent'], 'WebhookDelivery', Model\WebhookDelivery::class];
        yield 'webhooks.deliveries.list' => ['webhooks.deliveries.list', static fn(Client $c) => $c->webhooks->deliveries->list('wh_1', ['limit' => 2]), 'GET', '/webhooks/wh_1/deliveries?limit=2', null, 'WebhookDeliveryList', Model\WebhookDelivery::class];
        yield 'webhooks.deliveries.replay' => ['webhooks.deliveries.replay', static fn(Client $c) => $c->webhooks->deliveries->replay('wh_1', 'del/1'), 'POST', '/webhooks/wh_1/deliveries/del%2F1/replay', null, 'WebhookDelivery', Model\WebhookDelivery::class];

        yield 'suppressions.list' => ['suppressions.list', static fn(Client $c) => $c->suppressions->list(['reason' => 'bounce']), 'GET', '/suppressions?reason=bounce', null, 'SuppressionList', Model\Suppression::class];
        yield 'suppressions.create' => ['suppressions.create', static fn(Client $c) => $c->suppressions->create(['email' => 'zoe@example.com', 'detail' => 'Asked us']), 'POST', '/suppressions', ['email' => 'zoe@example.com', 'detail' => 'Asked us'], 'Suppression', Model\Suppression::class];
        yield 'suppressions.delete' => ['suppressions.delete', static fn(Client $c) => $c->suppressions->delete('zoe@example.com'), 'DELETE', '/suppressions/zoe@example.com', null, 'DeletedSuppression', Model\DeletedSuppression::class];
    }

    /**
     * @param \Closure(Client): mixed $call
     * @param class-string|null $class Null for a binary response.
     */
    #[DataProvider('operations')]
    public function testOperation(string $operationId, \Closure $call, string $method, string $path, mixed $body, string $schema, ?string $class): void
    {
        $operation = Spec::operations()[$operationId];
        $status = (int) array_key_first(array_filter(Spec::arr($operation['operation']['responses']), static fn(int|string $code): bool => (int) $code < 300, \ARRAY_FILTER_USE_KEY));
        if ($class === null) {
            self::assertSame('binary', Spec::schema($schema)['format']);
            $sample = "\x00\xff\r\n\x00";
            $client = $this->client(new Response($status, ['content-type' => 'application/octet-stream'], $sample));
        } else {
            $sample = self::sample($schema);
            $client = $this->client(self::json($status, $sample, ['x-request-id' => 'req_1']));
        }

        $result = $call($client);

        $request = $this->http->last();
        self::assertSame($operation['method'], $method, 'the spec method');
        self::assertSame($method, $request->getMethod());
        self::assertSame('https://api.test/v1' . $path, (string) $request->getUri());
        self::assertSame('Bearer is_test_key', $request->getHeaderLine('authorization'));
        if ($body === null) {
            self::assertSame('', (string) $request->getBody());
            self::assertFalse($request->hasHeader('content-type'));
        } else {
            self::assertSame('application/json', $request->getHeaderLine('content-type'));
            self::assertSame(json_encode($body === [] ? new \stdClass() : $body, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE), (string) $request->getBody());
        }
        $idempotent = \in_array($operationId, ['emails.send', 'emails.batch', 'events.send'], true);
        self::assertSame($idempotent, $request->hasHeader('idempotency-key'), 'Idempotency-Key only on idempotent sends');

        if ($class === null) {
            self::assertSame('application/octet-stream', $request->getHeaderLine('accept'));
            self::assertSame($sample, $result);

            return;
        }
        self::assertTrue($result instanceof Model\Model || $result instanceof Collection);
        if (str_ends_with($schema, 'List')) {
            self::assertInstanceOf(Collection::class, $result);
            foreach ($result->data as $item) {
                self::assertInstanceOf($class, $item);
            }
        } else {
            self::assertInstanceOf($class, $result);
        }
        self::assertSame($sample, $result->toArray());
        $response = $result->getLastResponse();
        self::assertNotNull($response);
        self::assertSame('req_1', $response->requestId());
        self::assertSame($status, $response->statusCode);
    }

    public function testEveryOperationIsCovered(): void
    {
        $covered = array_keys(iterator_to_array(self::operations()));
        $spec = array_keys(Spec::operations());
        sort($covered);
        sort($spec);
        self::assertSame($spec, $covered);
    }
}
