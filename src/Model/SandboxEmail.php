<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class SandboxEmail extends Model
{
    public function __construct(
        public readonly string $id,
        public readonly SandboxEmailPreview $preview,
        public readonly SandboxEmailEvent $event,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            id: $d->string('id'),
            preview: $d->model('preview', SandboxEmailPreview::class),
            event: $d->model('event', SandboxEmailEvent::class),
        ), $data);
    }
}
