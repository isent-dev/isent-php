<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

/**
 * A received email with parsed content, headers and attachment metadata.
 */
final class ReceivedEmailDetail extends Model
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $replyTo
     * @param array<string, string> $headers
     * @param list<ReceivedEmailAttachment> $attachments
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
        public readonly array $cc,
        public readonly array $replyTo,
        public readonly ?string $text,
        public readonly ?string $html,
        public readonly array $headers,
        public readonly ?string $messageId,
        public readonly ?string $inReplyTo,
        public readonly ?string $error,
        public readonly array $attachments,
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
            cc: $d->strings('cc'),
            replyTo: $d->strings('reply_to'),
            text: $d->nullableString('text'),
            html: $d->nullableString('html'),
            headers: $d->stringMap('headers'),
            messageId: $d->nullableString('message_id'),
            inReplyTo: $d->nullableString('in_reply_to'),
            error: $d->nullableString('error'),
            attachments: $d->list('attachments', ReceivedEmailAttachment::class),
        ), $data);
    }
}
