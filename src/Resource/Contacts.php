<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Internal\Http;
use Isent\Model\Collection;
use Isent\Model\Contact;
use Isent\Model\DeletedObject;

/**
 * Contacts, the audience of broadcasts and automations.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 *
 * @phpstan-type ListContactsParams array{search?: string, segment_id?: string, limit?: int, after?: string}
 */
final class Contacts extends ApiResource
{
    /** The values of a contact that are JSON objects. */
    private const OBJECTS = ['properties', 'topics.*'];

    /** A contact's topic subscriptions. */
    public readonly ContactTopics $topics;

    /**
     * @internal
     */
    public function __construct(Http $http)
    {
        parent::__construct($http);
        $this->topics = new ContactTopics($http);
    }

    /**
     * One page of contacts, newest first. `GET /contacts`
     *
     * @param ListContactsParams $params
     * @param RequestOptions $options
     *
     * @return Collection<Contact>
     */
    public function list(array $params = [], array $options = []): Collection
    {
        return $this->collection(Contact::class, 'GET', '/contacts', $params, null, $options);
    }

    /**
     * Every matching contact, fetching pages as you iterate.
     *
     * @param ListContactsParams $params
     * @param RequestOptions $options
     *
     * @return \Generator<int, Contact, mixed, void>
     */
    public function iterate(array $params = [], array $options = []): \Generator
    {
        return $this->paginate(Contact::class, '/contacts', $params, $options);
    }

    /**
     * `POST /contacts`. `properties` keys are kept as you write them.
     *
     * @param array{email: string, first_name?: string, last_name?: string, unsubscribed?: bool, properties?: array<string, string|int|float|bool|null>, topics?: list<array{id: string, subscribed: bool}>, segment_ids?: list<string>} $params
     * @param RequestOptions $options
     */
    public function create(array $params, array $options = []): Contact
    {
        return $this->model(Contact::class, 'POST', '/contacts', [], Body::prepare($params, self::OBJECTS), false, $options);
    }

    /**
     * By id or email address. `GET /contacts/{id}`
     *
     * @param RequestOptions $options
     */
    public function get(string $id, array $options = []): Contact
    {
        return $this->model(Contact::class, 'GET', self::path('/contacts/%s', $id), [], null, false, $options);
    }

    /**
     * Properties are merged into the existing ones. `PATCH /contacts/{id}`
     *
     * @param string $id The contact's id or email address.
     * @param array{first_name?: string|null, last_name?: string|null, unsubscribed?: bool, properties?: array<string, string|int|float|bool|null>, topics?: list<array{id: string, subscribed: bool}>} $params
     * @param RequestOptions $options
     */
    public function update(string $id, array $params, array $options = []): Contact
    {
        return $this->model(Contact::class, 'PATCH', self::path('/contacts/%s', $id), [], Body::prepare($params, self::OBJECTS), false, $options);
    }

    /**
     * `DELETE /contacts/{id}`
     *
     * @param string $id The contact's id or email address.
     * @param RequestOptions $options
     */
    public function delete(string $id, array $options = []): DeletedObject
    {
        return $this->model(DeletedObject::class, 'DELETE', self::path('/contacts/%s', $id), [], null, false, $options);
    }
}
