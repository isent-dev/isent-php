<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

/**
 * An email with its content and delivery events.
 */
final class EmailDetail extends Model
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $bcc
     * @param list<string> $replyTo
     * @param list<EmailTag> $tags
     * @param list<EmailAttachment> $attachments
     * @param list<EmailEvent> $events
     */
    public function __construct(
        /** Always "email". */
        public readonly string $object,
        /** Unique id, starts with `em_`. */
        public readonly string $id,
        public readonly string $from,
        public readonly array $to,
        public readonly array $cc,
        public readonly array $bcc,
        public readonly array $replyTo,
        public readonly string $subject,
        public readonly array $tags,
        public readonly array $attachments,
        /** One of `queued`, `scheduled`, `sent`, `delivered`, `delivery_delayed`, `opened`, `clicked`, `bounced`, `complained`, `suppressed`, `failed`, `canceled`. */
        public readonly string $status,
        /** The latest delivery event; the same as status. One of `queued`, `scheduled`, `sent`, `delivered`, `delivery_delayed`, `opened`, `clicked`, `bounced`, `complained`, `suppressed`, `failed`, `canceled`. */
        public readonly string $lastEvent,
        public readonly ?string $broadcastId,
        public readonly ?string $templateId,
        public readonly string $createdAt,
        public readonly ?string $scheduledAt,
        public readonly ?string $sentAt,
        /** Why the email failed or was not sent. */
        public readonly ?string $error,
        public readonly ?string $html,
        public readonly ?string $text,
        /** Delivery events, oldest first. */
        public readonly array $events,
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
            from: $d->string('from'),
            to: $d->strings('to'),
            cc: $d->strings('cc'),
            bcc: $d->strings('bcc'),
            replyTo: $d->strings('reply_to'),
            subject: $d->string('subject'),
            tags: $d->list('tags', EmailTag::class),
            attachments: $d->list('attachments', EmailAttachment::class),
            status: $d->string('status'),
            lastEvent: $d->string('last_event'),
            broadcastId: $d->nullableString('broadcast_id'),
            templateId: $d->nullableString('template_id'),
            createdAt: $d->string('created_at'),
            scheduledAt: $d->nullableString('scheduled_at'),
            sentAt: $d->nullableString('sent_at'),
            error: $d->nullableString('error'),
            html: $d->nullableString('html'),
            text: $d->nullableString('text'),
            events: $d->list('events', EmailEvent::class),
        ), $data);
    }
}
