<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Model;

/**
 * The delivery report.
 */
final class EmailDeliveredDetails extends Model
{
    /**
     * @param list<string>|null $recipients
     */
    public function __construct(
        public readonly ?string $smtpResponse,
        /** The recipients this report is about. */
        public readonly ?array $recipients,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            smtpResponse: $d->nullableString('smtpResponse'),
            recipients: $d->nullableStrings('recipients'),
        ), $data);
    }
}
