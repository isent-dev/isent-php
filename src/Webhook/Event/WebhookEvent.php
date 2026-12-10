<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Model;

/**
 * A webhook event: `type` says which, and the subclass types its `data`. Branch with `instanceof` (or `match` on
 * `type`); event types this SDK version does not know arrive as UnknownWebhookEvent.
 */
abstract class WebhookEvent extends Model
{
    /** The event class for each type. */
    public const TYPES = [
        'email.sent' => EmailSentEvent::class,
        'email.delivered' => EmailDeliveredEvent::class,
        'email.delivery_delayed' => EmailDeliveryDelayedEvent::class,
        'email.bounced' => EmailBouncedEvent::class,
        'email.complained' => EmailComplainedEvent::class,
        'email.opened' => EmailOpenedEvent::class,
        'email.clicked' => EmailClickedEvent::class,
        'email.suppressed' => EmailSuppressedEvent::class,
        'email.received' => EmailReceivedEvent::class,
        'email.scheduled' => EmailScheduledEvent::class,
        'email.failed' => EmailFailedEvent::class,
        'domain.created' => DomainCreatedEvent::class,
        'domain.updated' => DomainUpdatedEvent::class,
        'domain.deleted' => DomainDeletedEvent::class,
        'contact.created' => ContactCreatedEvent::class,
        'contact.updated' => ContactUpdatedEvent::class,
        'contact.deleted' => ContactDeletedEvent::class,
    ];

    public function __construct(
        /** The event type, such as `email.delivered`. */
        public readonly string $type,
        /** When the event happened (ISO 8601). */
        public readonly string $createdAt,
    ) {}

    /**
     * The typed event for a decoded webhook payload (`{ type, created_at, data }`).
     *
     * @param array<string, mixed> $payload
     *
     * @throws \UnexpectedValueException when the payload is not an event of its type.
     */
    public static function parse(array $payload): self
    {
        $type = (new Data($payload, self::class))->string('type');
        $class = self::TYPES[$type] ?? UnknownWebhookEvent::class;

        return $class::fromArray($payload);
    }
}
