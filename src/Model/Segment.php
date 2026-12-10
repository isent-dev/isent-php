<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class Segment extends Model
{
    /**
     * @param array<string, mixed>|null $filter
     */
    public function __construct(
        /** Always "segment". */
        public readonly string $object,
        /** Unique id, starts with `seg_`. */
        public readonly string $id,
        public readonly string $name,
        public readonly ?array $filter,
        public readonly int $contactsCount,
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
            name: $d->string('name'),
            filter: $d->nullableMap('filter'),
            contactsCount: $d->int('contacts_count'),
            createdAt: $d->string('created_at'),
        ), $data);
    }
}
