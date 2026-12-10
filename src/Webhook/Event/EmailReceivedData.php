<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\Model;

/**
 * What an `email.received` event carries.
 */
final class EmailReceivedData extends Model
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<ReceivedAttachment> $attachments
     */
    public function __construct(
        /** The stored inbound email. */
        public readonly string $emailId,
        /** The inbox it was filed in, if any. */
        public readonly ?string $inboxId,
        public readonly ?string $threadId,
        public readonly string $from,
        public readonly array $to,
        public readonly array $cc,
        public readonly string $subject,
        /** The Message-ID header. */
        public readonly ?string $messageId,
        public readonly array $attachments,
        /** When isent received it. */
        public readonly string $createdAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            emailId: $d->string('email_id'),
            inboxId: $d->nullableString('inbox_id'),
            threadId: $d->nullableString('thread_id'),
            from: $d->string('from'),
            to: $d->strings('to'),
            cc: $d->strings('cc'),
            subject: $d->string('subject'),
            messageId: $d->nullableString('message_id'),
            attachments: $d->list('attachments', ReceivedAttachment::class),
            createdAt: $d->string('created_at'),
        ), $data);
    }
}
