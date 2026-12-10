<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class Topic extends Model
{
    public function __construct(
        /** Always "topic". */
        public readonly string $object,
        /** Unique id, starts with `top_`. */
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $description,
        /** One of `opt_in`, `opt_out`. */
        public readonly string $defaultSubscription,
        /** One of `public`, `private`. */
        public readonly string $visibility,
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
            description: $d->nullableString('description'),
            defaultSubscription: $d->string('default_subscription'),
            visibility: $d->string('visibility'),
            createdAt: $d->string('created_at'),
        ), $data);
    }
}
