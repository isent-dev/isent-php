<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Model;

/**
 * The open.
 */
final class EmailOpenedDetails extends Model
{
    public function __construct(
        public readonly ?string $userAgent,
        public readonly ?string $ipAddress,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            userAgent: $d->nullableString('userAgent'),
            ipAddress: $d->nullableString('ipAddress'),
        ), $data);
    }
}
