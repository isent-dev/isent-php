<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Model\Collection;
use Isent\Model\ContactTopic;

/**
 * A contact's topic subscriptions: `$isent->contacts->topics`.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 */
final class ContactTopics extends ApiResource
{
    /**
     * The contact's subscription to every topic. `GET /contacts/{id}/topics`
     *
     * @param string $id The contact's id or email address.
     * @param RequestOptions $options
     *
     * @return Collection<ContactTopic>
     */
    public function list(string $id, array $options = []): Collection
    {
        return $this->collection(ContactTopic::class, 'GET', self::path('/contacts/%s/topics', $id), [], null, $options);
    }

    /**
     * Subscribes or unsubscribes; answers the subscriptions after the change. `PATCH /contacts/{id}/topics`
     *
     * @param string $id The contact's id or email address.
     * @param list<array{id: string, subscribed: bool}> $topics
     * @param RequestOptions $options
     *
     * @return Collection<ContactTopic>
     */
    public function update(string $id, array $topics, array $options = []): Collection
    {
        return $this->collection(ContactTopic::class, 'PATCH', self::path('/contacts/%s/topics', $id), [], Body::prepare($topics, ['*'], false), $options);
    }
}
