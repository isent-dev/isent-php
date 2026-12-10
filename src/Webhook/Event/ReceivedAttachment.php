<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Model;

/**
 * An attachment's metadata (the content is not in the event).
 */
final class ReceivedAttachment extends Model
{
    public function __construct(
        public readonly string $filename,
        /** MIME type. */
        public readonly string $contentType,
        /** Bytes. */
        public readonly int $size,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            filename: $d->string('filename'),
            contentType: $d->string('content_type'),
            size: $d->int('size'),
        ), $data);
    }
}
