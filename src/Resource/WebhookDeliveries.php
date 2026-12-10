<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Model\Collection;
use Isent\Model\WebhookDelivery;

/**
 * An endpoint's deliveries: `$isent->webhooks->deliveries`.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 *
 * @phpstan-type ListDeliveriesParams array{limit?: int, after?: string}
 */
final class WebhookDeliveries extends ApiResource
{
    /**
     * One page of an endpoint's deliveries, newest first. `GET /webhooks/{id}/deliveries`
     *
     * @param ListDeliveriesParams $params
     * @param RequestOptions $options
     *
     * @return Collection<WebhookDelivery>
     */
    public function list(string $id, array $params = [], array $options = []): Collection
    {
        return $this->collection(WebhookDelivery::class, 'GET', self::path('/webhooks/%s/deliveries', $id), $params, null, $options);
    }

    /**
     * Every delivery of an endpoint, fetching pages as you iterate.
     *
     * @param ListDeliveriesParams $params
     * @param RequestOptions $options
     *
     * @return \Generator<int, WebhookDelivery, mixed, void>
     */
    public function iterate(string $id, array $params = [], array $options = []): \Generator
    {
        return $this->paginate(WebhookDelivery::class, self::path('/webhooks/%s/deliveries', $id), $params, $options);
    }

    /**
     * Sends the same event again (same webhook-id) as a new delivery, tried once right away.
     * `POST /webhooks/{id}/deliveries/{deliveryId}/replay`
     *
     * @param RequestOptions $options
     */
    public function replay(string $id, string $deliveryId, array $options = []): WebhookDelivery
    {
        return $this->model(WebhookDelivery::class, 'POST', self::path('/webhooks/%s/deliveries/%s/replay', $id, $deliveryId), [], null, false, $options);
    }
}
