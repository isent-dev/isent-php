<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;

/**
 * An event type this SDK version does not know yet; its `data` is the decoded JSON as sent.
 */
final class UnknownWebhookEvent extends WebhookEvent
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        string $type,
        string $createdAt,
        public readonly array $data,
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
            createdAt: $d->nullableString('created_at') ?? '',
            data: $d->nullableMap('data') ?? [],
        ), $data);
    }
}
