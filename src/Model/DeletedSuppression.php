<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class DeletedSuppression extends Model
{
    public function __construct(
        /** Always "suppression". */
        public readonly string $object,
        public readonly string $id,
        public readonly string $email,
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
            email: $d->string('email'),
            deleted: $d->bool('deleted'),
        ), $data);
    }
}
