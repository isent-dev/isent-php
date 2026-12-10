<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;

/**
 * Delivery is taking longer; the email is still being retried (soft bounces too).
 */
final class EmailDeliveryDelayedEvent extends WebhookEvent
{
    public function __construct(
        string $type,
        string $createdAt,
        public readonly EmailDeliveryDelayedData $data,
    ) {
        parent::__construct($type, $createdAt);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            type: $d->string('type'),
            createdAt: $d->string('created_at'),
            data: $d->model('data', EmailDeliveryDelayedData::class),
        ), $data);
    }
}
