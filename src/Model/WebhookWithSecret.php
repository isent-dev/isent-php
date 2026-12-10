<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

/**
 * A webhook endpoint with its signing secret.
 */
final class WebhookWithSecret extends Model
{
    /**
     * @param list<string> $events
     */
    public function __construct(
        /** Always "webhook". */
        public readonly string $object,
        /** Unique id, starts with `wh_`. */
        public readonly string $id,
        public readonly string $url,
        public readonly ?string $description,
        public readonly array $events,
        /** One of `enabled`, `disabled`. */
        public readonly string $status,
        /** Start of the current run of failed deliveries; null when healthy. */
        public readonly ?string $failingSince,
        public readonly string $createdAt,
        /** whsec_..., shown only by create and rotate-secret. */
        public readonly string $signingSecret,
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
            url: $d->string('url'),
            description: $d->nullableString('description'),
            events: $d->strings('events'),
            status: $d->string('status'),
            failingSince: $d->nullableString('failing_since'),
            createdAt: $d->string('created_at'),
            signingSecret: $d->string('signing_secret'),
        ), $data);
    }

    /**
     * var_dump() and print_r() show the signing secret as "[redacted]" (var_export() cannot be hooked: it shows every
     * property). Read it from `$signingSecret`.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return $this->redactedDebugInfo(['signingSecret']);
    }
}
