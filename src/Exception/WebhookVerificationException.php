<?php

declare(strict_types=1);

namespace Isent\Exception;

/**
 * A webhook request did not verify. `getReason()` (also `getName()`) says why: `missing_headers`,
 * `invalid_timestamp`, `timestamp_too_old`, `timestamp_too_new`, `invalid_secret`, `invalid_signature` or
 * `invalid_payload`. Answer such a request with a 400.
 */
final class WebhookVerificationException extends IsentException
{
    public const MISSING_HEADERS = 'missing_headers';
    public const INVALID_TIMESTAMP = 'invalid_timestamp';
    public const TIMESTAMP_TOO_OLD = 'timestamp_too_old';
    public const TIMESTAMP_TOO_NEW = 'timestamp_too_new';
    public const INVALID_SECRET = 'invalid_secret';
    public const INVALID_SIGNATURE = 'invalid_signature';
    public const INVALID_PAYLOAD = 'invalid_payload';

    public function __construct(string $reason, string $message, ?\Throwable $previous = null)
    {
        parent::__construct($reason, $message, null, null, [], $previous);
    }

    public function getReason(): string
    {
        return $this->getName();
    }
}
