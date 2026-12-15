<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Exception\ApiException;
use Isent\Model\Contact;
use Isent\Model\Email;
use Isent\Tests\Support\TestCase;
use Psr\Http\Message\ResponseInterface;

final class PaginationTest extends TestCase
{
    /**
     * @param list<string> $ids
     */
    private static function page(string $schema, array $ids, bool $hasMore): ResponseInterface
    {
        $items = array_map(static fn(string $id): array => ['id' => $id] + self::sample($schema), $ids);

        return self::json(200, ['object' => 'list', 'has_more' => $hasMore, 'data' => $items]);
    }

    public function testWalksEveryPageWithTheLastIdAsAfter(): void
    {
        $client = $this->client(
            self::page('Email', ['em_1', 'em_2'], true),
            self::page('Email', ['em_3', 'em_4'], true),
            self::page('Email', ['em_5'], false),
        );

        $ids = [];
        foreach ($client->emails->iterate(['limit' => 2]) as $key => $email) {
            self::assertInstanceOf(Email::class, $email);
            $ids[$key] = $email->id;
        }

        self::assertSame(['em_1', 'em_2', 'em_3', 'em_4', 'em_5'], $ids);
        self::assertSame(['limit=2', 'limit=2&after=em_2', 'limit=2&after=em_4'], array_map(static fn($r) => $r->getUri()->getQuery(), $this->http->requests));
    }

    public function testStartsAfterTheGivenCursorAndKeepsTheFilters(): void
    {
        $client = $this->client(self::page('Contact', ['ct_9'], true), self::page('Contact', [], true));

        $contacts = iterator_to_array($client->contacts->iterate(['search' => 'acme', 'after' => 'ct_1']), false);

        self::assertInstanceOf(Contact::class, $contacts[0]);
        self::assertCount(1, $contacts);
        self::assertSame(['search=acme&after=ct_1', 'search=acme&after=ct_9'], array_map(static fn($r) => $r->getUri()->getQuery(), $this->http->requests));
    }

    public function testReceivedEmailsKeepRecipientAcrossPages(): void
    {
        $client = $this->client(self::page('ReceivedEmail', ['em_1'], true), self::page('ReceivedEmail', ['em_2'], false));

        $items = iterator_to_array($client->receivedEmails->iterate(['recipient' => 'help@example.com']), false);

        self::assertSame(['em_1', 'em_2'], array_column($items, 'id'));
        self::assertSame('recipient=help%40example.com&after=em_1', $this->http->last()->getUri()->getQuery());
    }

    public function testIsLazy(): void
    {
        $client = $this->client(self::page('Broadcast', ['bc_1', 'bc_2'], true));
        $iterator = $client->broadcasts->iterate();
        self::assertCount(0, $this->http->requests);

        self::assertSame('bc_1', $iterator->current()->id);
        self::assertCount(1, $this->http->requests);
    }

    public function testDeliveriesAndSuppressions(): void
    {
        $client = $this->client(self::page('WebhookDelivery', ['whd_1'], false), self::page('Suppression', ['sup_1'], false));

        self::assertSame('whd_1', iterator_to_array($client->webhooks->deliveries->iterate('wh_1', ['limit' => 1]))[0]->id);
        self::assertSame('sup_1', iterator_to_array($client->suppressions->iterate(['reason' => 'bounce']))[0]->id);
        self::assertSame('/v1/webhooks/wh_1/deliveries', $this->http->requests[0]->getUri()->getPath());
        self::assertSame('reason=bounce', $this->http->requests[1]->getUri()->getQuery());
    }

    public function testAnErrorIsThrownFromTheIterator(): void
    {
        $client = $this->client(self::page('Email', ['em_1'], true), self::error(404, 'not_found'));
        $seen = [];
        try {
            foreach ($client->emails->iterate() as $email) {
                $seen[] = $email->id;
            }
            self::fail('Expected an ApiException.');
        } catch (ApiException $error) {
            self::assertSame('not_found', $error->getName());
        }
        self::assertSame(['em_1'], $seen);
    }

    public function testAListIsIterableAndCountable(): void
    {
        $client = $this->client(self::page('Email', ['em_1', 'em_2'], true));
        $page = $client->emails->list();

        self::assertCount(2, $page);
        self::assertTrue($page->hasMore);
        self::assertSame('list', $page->object);
        self::assertSame(['em_1', 'em_2'], array_map(static fn(Email $e): string => $e->id, iterator_to_array($page)));
        self::assertSame($page->toArray(), $page->jsonSerialize());
    }
}
