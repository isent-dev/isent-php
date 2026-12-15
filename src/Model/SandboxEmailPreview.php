<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class SandboxEmailPreview extends Model
{
    public function __construct(
        public readonly string $subject,
        public readonly ?string $html,
        public readonly ?string $text,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            subject: $d->string('subject'),
            html: $d->nullableString('html'),
            text: $d->nullableString('text'),
        ), $data);
    }
}
