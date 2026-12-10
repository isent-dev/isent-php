<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Model\Broadcast;
use Isent\Model\Collection;
use Isent\Model\DeletedObject;

/**
 * Broadcasts: one email to a segment or every contact.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 *
 * @phpstan-type BroadcastParams array{name?: string, segment_id?: string|null, topic_id?: string|null, template_id?: string|null, from?: string|null, reply_to?: string|null, subject?: string, preview_text?: string|null, html?: string|null, text?: string|null}
 * @phpstan-type ListBroadcastsParams array{limit?: int, after?: string}
 */
final class Broadcasts extends ApiResource
{
    /**
     * One page of broadcasts, newest first. `GET /broadcasts`
     *
     * @param ListBroadcastsParams $params
     * @param RequestOptions $options
     *
     * @return Collection<Broadcast>
     */
    public function list(array $params = [], array $options = []): Collection
    {
        return $this->collection(Broadcast::class, 'GET', '/broadcasts', $params, null, $options);
    }

    /**
     * Every broadcast from `after` on, fetching pages as you iterate.
     *
     * @param ListBroadcastsParams $params
     * @param RequestOptions $options
     *
     * @return \Generator<int, Broadcast, mixed, void>
     */
    public function iterate(array $params = [], array $options = []): \Generator
    {
        return $this->paginate(Broadcast::class, '/broadcasts', $params, $options);
    }

    /**
     * Creates a draft. `POST /broadcasts`
     *
     * @param array{name: string, segment_id?: string|null, topic_id?: string|null, template_id?: string|null, from?: string|null, reply_to?: string|null, subject?: string, preview_text?: string|null, html?: string|null, text?: string|null} $params
     * @param RequestOptions $options
     */
    public function create(array $params, array $options = []): Broadcast
    {
        return $this->model(Broadcast::class, 'POST', '/broadcasts', [], Body::prepare($params), false, $options);
    }

    /**
     * `GET /broadcasts/{id}`
     *
     * @param RequestOptions $options
     */
    public function get(string $id, array $options = []): Broadcast
    {
        return $this->model(Broadcast::class, 'GET', self::path('/broadcasts/%s', $id), [], null, false, $options);
    }

    /**
     * Changes a draft. `PATCH /broadcasts/{id}`
     *
     * A field left out is unchanged; null clears `segment_id` (every contact), `topic_id`, `template_id`, `from`,
     * `reply_to`, `preview_text`, `html` and `text`.
     *
     * @param BroadcastParams $params
     * @param RequestOptions $options
     */
    public function update(string $id, array $params, array $options = []): Broadcast
    {
        return $this->model(Broadcast::class, 'PATCH', self::path('/broadcasts/%s', $id), [], Body::prepare($params), false, $options);
    }

    /**
     * `DELETE /broadcasts/{id}`
     *
     * @param RequestOptions $options
     */
    public function delete(string $id, array $options = []): DeletedObject
    {
        return $this->model(DeletedObject::class, 'DELETE', self::path('/broadcasts/%s', $id), [], null, false, $options);
    }

    /**
     * Sends now, or at `scheduled_at` (ISO 8601, "in 1 hour", or a DateTimeInterface). `POST /broadcasts/{id}/send`
     *
     * @param array{scheduled_at?: string|\DateTimeInterface} $params
     * @param RequestOptions $options
     */
    public function send(string $id, array $params = [], array $options = []): Broadcast
    {
        return $this->model(Broadcast::class, 'POST', self::path('/broadcasts/%s/send', $id), [], Body::prepare($params), false, $options);
    }

    /**
     * Cancels a scheduled broadcast. `POST /broadcasts/{id}/cancel`
     *
     * @param RequestOptions $options
     */
    public function cancel(string $id, array $options = []): Broadcast
    {
        return $this->model(Broadcast::class, 'POST', self::path('/broadcasts/%s/cancel', $id), [], null, false, $options);
    }
}
