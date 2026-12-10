<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Model;

/**
 * The rejection report.
 */
final class EmailFailedDetails extends Model
{
    public function __construct(
        public readonly ?string $reason,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            reason: $d->nullableString('reason'),
        ), $data);
    }
}
