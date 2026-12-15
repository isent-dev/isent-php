<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

/**
 * An attachment's metadata (the content is not returned).
 */
final class EmailAttachment extends Model
{
    public function __construct(
        public readonly string $filename,
        /** MIME type. */
        public readonly string $contentType,
        /** Bytes. */
        public readonly int $size,
        /** The bare Content-ID for inline attachments. */
        public readonly ?string $contentId = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            filename: $d->string('filename'),
            contentType: $d->string('contentType'),
            size: $d->int('size'),
            contentId: $d->nullableString('content_id'),
        ), $data);
    }
}
