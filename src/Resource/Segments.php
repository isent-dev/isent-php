<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Internal\Http;
use Isent\Model\Collection;
use Isent\Model\DeletedObject;
use Isent\Model\Segment;

/**
 * Segments: groups of contacts, by filter or by hand.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 */
final class Segments extends ApiResource
{
    /** The values of a segment that are JSON objects. */
    private const OBJECTS = ['filter'];

    /** A segment's members. */
    public readonly SegmentContacts $contacts;

    /**
     * @internal
     */
    public function __construct(Http $http)
    {
        parent::__construct($http);
        $this->contacts = new SegmentContacts($http);
    }

    /**
     * Every segment. `GET /segments`
     *
     * @param RequestOptions $options
     *
     * @return Collection<Segment>
     */
    public function list(array $options = []): Collection
    {
        return $this->collection(Segment::class, 'GET', '/segments', [], null, $options);
    }

    /**
     * `POST /segments`. The `filter` is kept as you write it.
     *
     * @param array{name: string, filter?: array<string, mixed>} $params
     * @param RequestOptions $options
     */
    public function create(array $params, array $options = []): Segment
    {
        return $this->model(Segment::class, 'POST', '/segments', [], Body::prepare($params, self::OBJECTS), false, $options);
    }

    /**
     * `GET /segments/{id}`
     *
     * @param RequestOptions $options
     */
    public function get(string $id, array $options = []): Segment
    {
        return $this->model(Segment::class, 'GET', self::path('/segments/%s', $id), [], null, false, $options);
    }

    /**
     * `PATCH /segments/{id}`. A null `filter` makes the segment static.
     *
     * @param array{name?: string, filter?: array<string, mixed>|null} $params
     * @param RequestOptions $options
     */
    public function update(string $id, array $params, array $options = []): Segment
    {
        return $this->model(Segment::class, 'PATCH', self::path('/segments/%s', $id), [], Body::prepare($params, self::OBJECTS), false, $options);
    }

    /**
     * `DELETE /segments/{id}`
     *
     * @param RequestOptions $options
     */
    public function delete(string $id, array $options = []): DeletedObject
    {
        return $this->model(DeletedObject::class, 'DELETE', self::path('/segments/%s', $id), [], null, false, $options);
    }
}
