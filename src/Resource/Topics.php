<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Model\Collection;
use Isent\Model\DeletedObject;
use Isent\Model\Topic;

/**
 * Topics contacts subscribe to.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 */
final class Topics extends ApiResource
{
    /**
     * Every topic. `GET /topics`
     *
     * @param RequestOptions $options
     *
     * @return Collection<Topic>
     */
    public function list(array $options = []): Collection
    {
        return $this->collection(Topic::class, 'GET', '/topics', [], null, $options);
    }

    /**
     * `POST /topics`
     *
     * @param array{name: string, description?: string, default_subscription?: 'opt_in'|'opt_out', visibility?: 'public'|'private'} $params
     * @param RequestOptions $options
     */
    public function create(array $params, array $options = []): Topic
    {
        return $this->model(Topic::class, 'POST', '/topics', [], Body::prepare($params), false, $options);
    }

    /**
     * `GET /topics/{id}`
     *
     * @param RequestOptions $options
     */
    public function get(string $id, array $options = []): Topic
    {
        return $this->model(Topic::class, 'GET', self::path('/topics/%s', $id), [], null, false, $options);
    }

    /**
     * `PATCH /topics/{id}`
     *
     * @param array{name?: string, description?: string|null, default_subscription?: 'opt_in'|'opt_out', visibility?: 'public'|'private'} $params
     * @param RequestOptions $options
     */
    public function update(string $id, array $params, array $options = []): Topic
    {
        return $this->model(Topic::class, 'PATCH', self::path('/topics/%s', $id), [], Body::prepare($params), false, $options);
    }

    /**
     * `DELETE /topics/{id}`
     *
     * @param RequestOptions $options
     */
    public function delete(string $id, array $options = []): DeletedObject
    {
        return $this->model(DeletedObject::class, 'DELETE', self::path('/topics/%s', $id), [], null, false, $options);
    }
}
