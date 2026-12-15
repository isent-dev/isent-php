<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Internal\Body;
use Isent\Model\EventAccepted;

/**
 * Events that start automations.
 *
 * @phpstan-import-type RequestOptions from ApiResource
 */
final class Events extends ApiResource
{
    /**
     * Records an event about a contact (by `contact_id` or `email`) and starts the automations it triggers. An
     * Idempotency-Key is generated for you. The `payload` is kept as you write it. `POST /events`
     * A partial 202 sets `limitReached`. If the allowance blocks all matching runs, the API
     * returns 429 `monthly_quota_exceeded`.
     *
     * @param array{event: string, contact_id?: string, email?: string, payload?: array<string, mixed>} $params
     * @param RequestOptions $options
     */
    public function send(array $params, array $options = []): EventAccepted
    {
        return $this->model(EventAccepted::class, 'POST', '/events', [], Body::prepare($params, ['payload']), true, $options);
    }
}
