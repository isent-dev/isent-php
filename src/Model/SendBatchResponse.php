<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

final class SendBatchResponse extends Model
{
    /**
     * @param list<SendEmailResponse> $data
     */
    public function __construct(
        /** One id per email, in request order. */
        public readonly array $data,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): static
    {
        $d = new Data($data, self::class);

        return self::attach(new self(
            data: $d->list('data', SendEmailResponse::class),
        ), $data);
    }
}
