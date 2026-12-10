<?php

declare(strict_types=1);

namespace Isent\Exception;

/**
 * The API answered with an error. `getName()` is the API's error code (`validation_error`, `not_found`,
 * `rate_limit_exceeded`, ...), or `unknown_error` when the answer could not be read; `getStatusCode()` is the HTTP
 * status.
 */
final class ApiException extends IsentException
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        string $name,
        string $message,
        int $statusCode,
        ?string $requestId = null,
        array $headers = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($name, $message, $statusCode, $requestId, $headers, $previous);
    }

    public function getStatusCode(): int
    {
        return (int) parent::getStatusCode();
    }
}
