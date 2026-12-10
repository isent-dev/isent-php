<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Model;

/**
 * The bounce report. email.bounced always means a permanent bounce.
 */
final class EmailBouncedDetails extends Model
{
    /**
     * @param list<string>|null $recipients
     */
    public function __construct(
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
            bounceType: $d->nullableString('bounceType'),
            bounceSubType: $d->nullableString('bounceSubType'),
            recipients: $d->nullableStrings('recipients'),
            diagnostic: $d->nullableString('diagnostic'),
        ), $data);
    }
}
