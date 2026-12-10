<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class Webhook extends Model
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
        ), $data);
    }
}
