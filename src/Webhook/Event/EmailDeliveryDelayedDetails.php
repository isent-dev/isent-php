<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Model;

/**
 * The delay report, or a soft (transient) bounce: those arrive as email.delivery_delayed, never as email.bounced.
 */
final class EmailDeliveryDelayedDetails extends Model
{
    /**
     * @param list<string>|null $recipients
     */
    public function __construct(
        public readonly ?string $delayType,
        /** When delivery stops being retried. */
        public readonly ?string $expiresAt,
        public readonly ?string $bounceType,
        public readonly ?string $bounceSubType,
        /** The recipients this report is about. */
        public readonly ?array $recipients,
        /** The receiving server's answer, e.g. 550 5.1.1 user unknown. */
        public readonly ?string $diagnostic,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            delayType: $d->nullableString('delayType'),
            expiresAt: $d->nullableString('expiresAt'),
            bounceType: $d->nullableString('bounceType'),
            bounceSubType: $d->nullableString('bounceSubType'),
            recipients: $d->nullableStrings('recipients'),
            diagnostic: $d->nullableString('diagnostic'),
        ), $data);
    }
}
