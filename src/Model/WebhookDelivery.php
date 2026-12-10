<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class WebhookDelivery extends Model
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        /** Always "webhook_delivery". */
        public readonly string $object,
        /** Unique id, starts with `whd_`. */
        public readonly string $id,
        public readonly string $webhookId,
        /** Sent as webhook-id; the same on every retry and replay. */
        public readonly string $eventId,
        public readonly string $eventType,
        /** One of `pending`, `retrying`, `succeeded`, `failed`. */
        public readonly string $status,
        public readonly int $attempt,
        public readonly ?int $responseStatus,
        public readonly ?string $responseBody,
        public readonly ?int $durationMs,
        public readonly ?string $nextAttemptAt,
        public readonly ?string $lastAttemptAt,
        public readonly string $createdAt,
        /** The event as delivered: { type, created_at, data }. */
        public readonly array $payload,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            object: $d->string('object'),
            id: $d->string('id'),
            webhookId: $d->string('webhook_id'),
            eventId: $d->string('event_id'),
            eventType: $d->string('event_type'),
            status: $d->string('status'),
            attempt: $d->int('attempt'),
            responseStatus: $d->nullableInt('response_status'),
            responseBody: $d->nullableString('response_body'),
            durationMs: $d->nullableInt('duration_ms'),
            nextAttemptAt: $d->nullableString('next_attempt_at'),
            lastAttemptAt: $d->nullableString('last_attempt_at'),
            createdAt: $d->string('created_at'),
            payload: $d->map('payload'),
        ), $data);
    }
}
