<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;

/**
 * Recipients were skipped because they are suppressed.
 */
final class EmailSuppressedEvent extends WebhookEvent
{
    public function __construct(
        string $type,
        string $createdAt,
        public readonly EmailSuppressedData $data,
    ) {
        parent::__construct($type, $createdAt);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            type: $d->string('type'),
            createdAt: $d->string('created_at'),
            data: $d->model('data', EmailSuppressedData::class),
        ), $data);
    }
}
