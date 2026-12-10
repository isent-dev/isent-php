<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

/**
 * What a delete returns.
 */
final class DeletedObject extends Model
{
    public function __construct(
        /** One of `domain`, `api_key`, `contact`, `segment`, `topic`, `broadcast`, `template`, `webhook`. */
        public readonly string $object,
        public readonly string $id,
        public readonly bool $deleted,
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
            deleted: $d->bool('deleted'),
        ), $data);
    }
}
