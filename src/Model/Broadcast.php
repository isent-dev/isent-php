<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class Broadcast extends Model
{
    public function __construct(
        /** Always "broadcast". */
        public readonly string $object,
        /** Unique id, starts with `bc_`. */
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $segmentId,
        public readonly ?string $topicId,
        public readonly ?string $templateId,
        public readonly ?string $from,
        public readonly ?string $replyTo,
        public readonly string $subject,
        public readonly ?string $previewText,
        public readonly ?string $html,
        public readonly ?string $text,
        /** One of `draft`, `scheduled`, `held`, `sending`, `sent`, `canceled`. */
        public readonly string $status,
        public readonly ?int $recipientCount,
        public readonly ?string $scheduledAt,
        public readonly ?string $sentAt,
        public readonly string $createdAt,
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
            name: $d->string('name'),
            segmentId: $d->nullableString('segment_id'),
            topicId: $d->nullableString('topic_id'),
            templateId: $d->nullableString('template_id'),
            from: $d->nullableString('from'),
            replyTo: $d->nullableString('reply_to'),
            subject: $d->string('subject'),
            previewText: $d->nullableString('preview_text'),
            html: $d->nullableString('html'),
            text: $d->nullableString('text'),
            status: $d->string('status'),
            recipientCount: $d->nullableInt('recipient_count'),
            scheduledAt: $d->nullableString('scheduled_at'),
            sentAt: $d->nullableString('sent_at'),
            createdAt: $d->string('created_at'),
        ), $data);
    }
}
