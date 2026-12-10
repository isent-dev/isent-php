<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class Suppression extends Model
{
    public function __construct(
        /** Always "suppression". */
        public readonly string $object,
        /** Unique id, starts with `sup_`. */
        public readonly string $id,
        public readonly string $email,
        /** One of `bounce`, `complaint`, `unsubscribe`, `manual`. */
        public readonly string $reason,
        /** The email that bounced or was marked as spam. */
        public readonly ?string $sourceEmailId,
        public readonly ?string $detail,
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
            email: $d->string('email'),
            reason: $d->string('reason'),
            sourceEmailId: $d->nullableString('source_email_id'),
            detail: $d->nullableString('detail'),
            createdAt: $d->string('created_at'),
        ), $data);
    }
}
