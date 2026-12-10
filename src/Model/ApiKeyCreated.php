<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\Internal\Data;

/**
 * A new API key, with its token.
 */
final class ApiKeyCreated extends Model
{
    public function __construct(
        /** Always "api_key". */
        public readonly string $object,
        /** Unique id, starts with `key_`. */
        public readonly string $id,
        public readonly string $name,
        /** The start of the token, to recognise the key. */
        public readonly string $tokenPrefix,
        /** One of `full_access`, `sending_access`. */
        public readonly string $permission,
        /** The one domain a sending_access key may send from; null for all. */
        public readonly ?string $domainId,
        public readonly ?string $lastUsedAt,
        public readonly string $createdAt,
        /**
         * When the key stops working; null when it never does. Keys from `isent login --web` expire, and a key
         * created with an expiring key expires with it.
         */
        public readonly ?string $expiresAt,
        /**
         * The API key this key was created with; null when a person created it (in the dashboard or with
         * `isent login --web`). Revoking that key revokes this one too.
         */
        public readonly ?string $parentKeyId,
        /** The API key. Returned only here: store it now. */
        public readonly string $token,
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
            tokenPrefix: $d->string('token_prefix'),
            permission: $d->string('permission'),
            domainId: $d->nullableString('domain_id'),
            lastUsedAt: $d->nullableString('last_used_at'),
            createdAt: $d->string('created_at'),
            expiresAt: $d->nullableString('expires_at'),
            parentKeyId: $d->nullableString('parent_key_id'),
            token: $d->string('token'),
        ), $data);
    }

    /**
     * var_dump() and print_r() show the token as "[redacted]" (var_export() cannot be hooked: it shows every
     * property). Read it from `$token`.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return $this->redactedDebugInfo(['token']);
    }
}
