<?php

declare(strict_types=1);

namespace Isent\Webhook\Event;

use Isent\Internal\Data;
use Isent\Model\EmailTag;
use Isent\Model\Model;

/**
 * What an `email.suppressed` event carries.
 */
final class EmailSuppressedData extends Model
{
    /**
     * @param list<string> $to
     * @param list<EmailTag> $tags
     * @param list<string> $recipients
     */
    public function __construct(
        public readonly string $emailId,
        public readonly string $from,
        public readonly array $to,
        public readonly string $subject,
        public readonly array $tags,
        public readonly ?string $broadcastId,
        /** When the email was created. */
        public readonly string $createdAt,
        /** Recipients left out because they are on the suppression list. */
        public readonly array $recipients,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            emailId: $d->string('email_id'),
            from: $d->string('from'),
            to: $d->strings('to'),
            subject: $d->string('subject'),
            tags: $d->list('tags', EmailTag::class),
            broadcastId: $d->nullableString('broadcast_id'),
            createdAt: $d->string('created_at'),
            recipients: $d->strings('recipients'),
        ), $data);
    }
}
