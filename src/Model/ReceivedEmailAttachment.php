<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

/**
 * Attachment metadata for a received email.
 */
final class ReceivedEmailAttachment extends Model
{
    public function __construct(
        public readonly ?string $id,
        public readonly string $filename,
        public readonly string $contentType,
        public readonly int $size,
        public readonly ?string $contentId,
        /** One of `attachment`, `inline`, or null. */
        public readonly ?string $disposition,
        /** Storage metadata exists. Retention or deletion can still make the file unavailable. */
        public readonly bool $available,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            id: $d->nullableString('id'),
            filename: $d->string('filename'),
            contentType: $d->string('content_type'),
            size: $d->int('size'),
            contentId: $d->nullableString('content_id'),
            disposition: $d->nullableString('disposition'),
            available: $d->bool('available'),
        ), $data);
    }
}
