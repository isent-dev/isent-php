<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class EmailTag extends Model
{
    public function __construct(
        public readonly string $name,
        public readonly string $value,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            name: $d->string('name'),
            value: $d->string('value'),
        ), $data);
    }
}
