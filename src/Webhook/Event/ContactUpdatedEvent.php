<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Contact;

/**
 * A contact changed, unsubscribed or changed topics.
 */
final class ContactUpdatedEvent extends WebhookEvent
{
    public function __construct(
        string $type,
        string $createdAt,
        public readonly Contact $data,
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
            data: $d->model('data', Contact::class),
        ), $data);
    }
}
