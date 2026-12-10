<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class SegmentContactRemoved extends Model
{
    public function __construct(
        /** Always "segment". */
        public readonly string $object,
        public readonly string $id,
        public readonly int $contactsCount,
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
            contactsCount: $d->int('contacts_count'),
        ), $data);
    }
}
