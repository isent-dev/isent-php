<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Model;

/**
 * The complaint report.
 */
final class EmailComplainedDetails extends Model
{
    /**
     * @param list<string>|null $recipients
     */
    public function __construct(
        /** The recipients this report is about. */
        public readonly ?array $recipients,
        public readonly ?string $feedbackType,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            recipients: $d->nullableStrings('recipients'),
            feedbackType: $d->nullableString('feedbackType'),
        ), $data);
    }
}
