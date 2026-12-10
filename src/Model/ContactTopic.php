<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class ContactTopic extends Model
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        /** Whether the contact receives broadcasts sent to this topic. */
        public readonly bool $subscribed,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            id: $d->string('id'),
            name: $d->string('name'),
            subscribed: $d->bool('subscribed'),
        ), $data);
    }
}
