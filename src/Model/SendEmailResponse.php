<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class SendEmailResponse extends Model
{
    public function __construct(
        /** Unique id, starts with `em_`. */
        public readonly string $id,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            id: $d->string('id'),
        ), $data);
    }
}
