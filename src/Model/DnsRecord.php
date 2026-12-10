<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class DnsRecord extends Model
{
    public function __construct(
        /** One of `ownership`, `dkim`, `spf`, `dmarc`, `receiving`, `tracking`. */
        public readonly string $record,
        /** One of `TXT`, `MX`, `CNAME`. */
        public readonly string $type,
        public readonly string $name,
        public readonly string $value,
        public readonly ?int $priority,
        public readonly string $ttl,
        /** One of `not_started`, `pending`, `verified`, `temporary_failure`, `failed`. */
        public readonly string $status,
        public readonly bool $required,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            record: $d->string('record'),
            type: $d->string('type'),
            name: $d->string('name'),
            value: $d->string('value'),
            priority: $d->nullableInt('priority'),
            ttl: $d->string('ttl'),
            status: $d->string('status'),
            required: $d->bool('required'),
        ), $data);
    }
}
