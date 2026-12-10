<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class AutomationRun extends Model
{
    public function __construct(
        /** Always "automation_run". */
        public readonly string $object,
        /** Unique id, starts with `run_`. */
        public readonly string $id,
        public readonly string $automationId,
        /** One of `running`, `waiting`, `completed`, `failed`, `canceled`, `exited`. */
        public readonly string $status,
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
            automationId: $d->string('automation_id'),
            status: $d->string('status'),
        ), $data);
    }
}
