<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class TemplateVariable extends Model
{
    public function __construct(
        public readonly string $key,
        /** One of `string`, `number`, `url`, `date`. */
        public readonly string $type,
        public readonly ?string $fallback,
        /**
         * true: a send fails unless it passes this variable (the fallback is not used). false: optional, empty when
         * neither a value nor a fallback is given. Null (left out): the fallback, else the send fails.
         */
        public readonly ?bool $required,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            key: $d->string('key'),
            type: $d->string('type'),
            fallback: $d->nullableString('fallback'),
            required: $d->nullableBool('required'),
        ), $data);
    }
}
