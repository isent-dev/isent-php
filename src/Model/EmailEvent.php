<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class EmailEvent extends Model
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        /** One of `scheduled`, `sent`, `delivered`, `delivery_delayed`, `opened`, `clicked`, `bounced`, `complained`, `suppressed`, `failed`, `received`, `canceled`. */
        public readonly string $type,
        public readonly string $occurredAt,
        /** Event details: bounce type and diagnostic, clicked link, user agent ... */
        public readonly array $data,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            type: $d->string('type'),
            occurredAt: $d->string('occurred_at'),
            data: $d->map('data'),
        ), $data);
    }
}
