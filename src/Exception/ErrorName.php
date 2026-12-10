<?php

declare(strict_types=1);

namespace Isent\Exception;

/**
 * The error codes `IsentException::getName()` returns: the API's (from its `ApiError` enum) and the client's own.
 * The API may add codes; unknown ones are passed through as sent.
 */
final class ErrorName
{
    // The API's codes.
    public const VALIDATION_ERROR = 'validation_error';
    public const MISSING_API_KEY = 'missing_api_key';
    public const INVALID_API_KEY = 'invalid_api_key';
    public const RESTRICTED_API_KEY = 'restricted_api_key';
    public const FORBIDDEN = 'forbidden';
    public const NOT_FOUND = 'not_found';
    public const CONFLICT = 'conflict';
    public const RATE_LIMIT_EXCEEDED = 'rate_limit_exceeded';
    public const DAILY_QUOTA_EXCEEDED = 'daily_quota_exceeded';
    public const MONTHLY_QUOTA_EXCEEDED = 'monthly_quota_exceeded';
    public const PLAN_LIMIT_REACHED = 'plan_limit_reached';
    public const SENDING_RESTRICTED = 'sending_restricted';
    public const DAILY_LIMIT_REACHED = 'daily_limit_reached';
    public const EMAIL_NOT_VERIFIED = 'email_not_verified';
    public const SENDING_PAUSED = 'sending_paused';
    public const INVALID_FROM_ADDRESS = 'invalid_from_address';
    public const INVALID_ATTACHMENT = 'invalid_attachment';
    public const INVALID_SCHEDULED_AT = 'invalid_scheduled_at';
    public const INVALID_IDEMPOTENCY_KEY = 'invalid_idempotency_key';
    public const INVALID_IDEMPOTENT_REQUEST = 'invalid_idempotent_request';
    public const CONCURRENT_IDEMPOTENT_REQUESTS = 'concurrent_idempotent_requests';
    public const INVALID_SIGNATURE = 'invalid_signature';
    public const NOT_IMPLEMENTED = 'not_implemented';
    public const INTERNAL_SERVER_ERROR = 'internal_server_error';

    // Client-side codes (missing_api_key and invalid_attachment are above).
    public const NETWORK_ERROR = 'network_error';
    public const TIMEOUT = 'timeout';
    public const UNKNOWN_ERROR = 'unknown_error';

    /** The API's codes, as listed in the OpenAPI document. */
    public const API = [
        self::VALIDATION_ERROR,
        self::MISSING_API_KEY,
        self::INVALID_API_KEY,
        self::RESTRICTED_API_KEY,
        self::FORBIDDEN,
        self::NOT_FOUND,
        self::CONFLICT,
        self::RATE_LIMIT_EXCEEDED,
        self::DAILY_QUOTA_EXCEEDED,
        self::MONTHLY_QUOTA_EXCEEDED,
        self::PLAN_LIMIT_REACHED,
        self::SENDING_RESTRICTED,
        self::DAILY_LIMIT_REACHED,
        self::EMAIL_NOT_VERIFIED,
        self::SENDING_PAUSED,
        self::INVALID_FROM_ADDRESS,
        self::INVALID_ATTACHMENT,
        self::INVALID_SCHEDULED_AT,
        self::INVALID_IDEMPOTENCY_KEY,
        self::INVALID_IDEMPOTENT_REQUEST,
        self::CONCURRENT_IDEMPOTENT_REQUESTS,
        self::INVALID_SIGNATURE,
        self::NOT_IMPLEMENTED,
        self::INTERNAL_SERVER_ERROR,
    ];

    private function __construct() {}
}
