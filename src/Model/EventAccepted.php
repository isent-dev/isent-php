<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class EventAccepted extends Model
{
    /**
     * @param list<AutomationRun> $runs
     */
    public function __construct(
        /** Always "event". */
        public readonly string $object,
        public readonly string $event,
        /** The contact the event is about (created when the email was new). */
        public readonly string $contactId,
        /** The automation runs this event started. */
        public readonly array $runs,
        /** True when the monthly allowance blocked additional matching runs. */
        public readonly ?bool $limitReached = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            object: $d->string('object'),
            event: $d->string('event'),
            contactId: $d->string('contact_id'),
            runs: $d->list('runs', AutomationRun::class),
            limitReached: $d->nullableBool('limit_reached'),
        ), $data);
    }
}
