<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

/**
 * A received email without its content.
 */
final class ReceivedEmail extends Model
{
    /**
     * @param list<string> $to
     */
    public function __construct(
        /** Always `email`. */
        public readonly string $object,
        public readonly string $id,
        /** Always `inbound`. */
        public readonly string $direction,
        public readonly ?string $domainId,
        public readonly string $from,
        public readonly array $to,
        public readonly string $subject,
        /** The delivery address, which can differ from the To header. */
        public readonly ?string $envelopeRecipient,
        public readonly string $receivedAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            object: $d->string('object'),
            id: $d->string('id'),
            direction: $d->string('direction'),
            domainId: $d->nullableString('domain_id'),
            from: $d->string('from'),
            to: $d->strings('to'),
            subject: $d->string('subject'),
            envelopeRecipient: $d->nullableString('envelope_recipient'),
            receivedAt: $d->string('received_at'),
        ), $data);
    }
}
