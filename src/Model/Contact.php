<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class Contact extends Model
{
    /**
     * @param array<string, mixed> $properties
     */
    public function __construct(
        /** Always "contact". */
        public readonly string $object,
        /** Unique id, starts with `ct_`. */
        public readonly string $id,
        public readonly string $email,
        public readonly ?string $firstName,
        public readonly ?string $lastName,
        /** Unsubscribed from every broadcast. */
        public readonly bool $unsubscribed,
        public readonly array $properties,
        public readonly string $createdAt,
        public readonly string $updatedAt,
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
            firstName: $d->nullableString('first_name'),
            lastName: $d->nullableString('last_name'),
            unsubscribed: $d->bool('unsubscribed'),
            properties: $d->map('properties'),
            createdAt: $d->string('created_at'),
            updatedAt: $d->string('updated_at'),
        ), $data);
    }
}
