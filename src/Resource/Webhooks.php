<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Internal\Http;
use Isent\Model\Collection;
use Isent\Model\DeletedObject;
use Isent\Model\Webhook;
use Isent\Model\WebhookDelivery;
use Isent\Model\WebhookWithSecret;
use Isent\Webhook\Event\WebhookEvent;
use Isent\Webhook\WebhookVerifier;

/**
 * Webhook endpoints.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 */
final class Webhooks extends ApiResource
{
    /** An endpoint's deliveries. */
    public readonly WebhookDeliveries $deliveries;

    /**
     * @internal
     */
    public function __construct(Http $http)
    {
        parent::__construct($http);
        $this->deliveries = new WebhookDeliveries($http);
    }

    /**
     * Every endpoint, oldest first. `GET /webhooks`
     *
     * @param RequestOptions $options
     *
     * @return Collection<Webhook>
     */
    public function list(array $options = []): Collection
    {
        return $this->collection(Webhook::class, 'GET', '/webhooks', [], null, $options);
    }

    /**
     * Creates an endpoint; the answer carries its signing secret, shown only here. `POST /webhooks`
     *
     * @param array{url: string, events: list<string>, description?: string} $params
     * @param RequestOptions $options
     */
    public function create(array $params, array $options = []): WebhookWithSecret
    {
        return $this->model(WebhookWithSecret::class, 'POST', '/webhooks', [], Body::prepare($params), false, $options);
    }

    /**
     * `GET /webhooks/{id}` (without the secret).
     *
     * @param RequestOptions $options
     */
    public function get(string $id, array $options = []): Webhook
    {
        return $this->model(Webhook::class, 'GET', self::path('/webhooks/%s', $id), [], null, false, $options);
    }

    /**
     * `PATCH /webhooks/{id}`
     *
     * A field left out is unchanged; null clears `description`.
     *
     * @param array{url?: string, events?: list<string>, description?: string|null, status?: 'enabled'|'disabled'} $params
     * @param RequestOptions $options
     */
    public function update(string $id, array $params, array $options = []): Webhook
    {
        return $this->model(Webhook::class, 'PATCH', self::path('/webhooks/%s', $id), [], Body::prepare($params), false, $options);
    }

    /**
     * `DELETE /webhooks/{id}`
     *
     * @param RequestOptions $options
     */
    public function delete(string $id, array $options = []): DeletedObject
    {
        return $this->model(DeletedObject::class, 'DELETE', self::path('/webhooks/%s', $id), [], null, false, $options);
    }

    /**
     * Issues a new signing secret; the old one stops working. `POST /webhooks/{id}/rotate-secret`
     *
     * @param RequestOptions $options
     */
    public function rotateSecret(string $id, array $options = []): WebhookWithSecret
    {
        return $this->model(WebhookWithSecret::class, 'POST', self::path('/webhooks/%s/rotate-secret', $id), [], null, false, $options);
    }

    /**
     * Sends one signed sample event right away without retries or affecting endpoint failure status. `POST /webhooks/{id}/test`
     *
     * @param array{event?: string} $params
     * @param RequestOptions $options
     */
    public function test(string $id, array $params = [], array $options = []): WebhookDelivery
    {
        return $this->model(WebhookDelivery::class, 'POST', self::path('/webhooks/%s/test', $id), [], Body::prepare($params), false, $options);
    }

    /**
     * Verifies a webhook request and returns its event; the same as `(new WebhookVerifier($secret))->verify(...)`.
     *
     * @param string $payload The raw request body, exactly as received.
     * @param array<array-key, string|list<string>|null> $headers The request headers (any letter case).
     * @param string $secret The endpoint's signing secret, `whsec_...`.
     *
     * @throws \Isent\Exception\WebhookVerificationException
     */
    public function verify(string $payload, array $headers, #[\SensitiveParameter] string $secret): WebhookEvent
    {
        return (new WebhookVerifier($secret))->verify($payload, $headers);
    }
}
