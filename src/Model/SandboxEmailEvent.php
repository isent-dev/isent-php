<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class SandboxEmailEvent extends Model
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        /** One of `email.delivered`, `email.bounced`, `email.complained`, `email.received`. */
        public readonly string $type,
        public readonly string $createdAt,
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
            createdAt: $d->string('created_at'),
            data: $d->map('data'),
        ), $data);
    }
}
