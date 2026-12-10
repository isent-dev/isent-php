<?php

declare(strict_types=1);

namespace Isent\Exception;

/**
 * Every error this SDK throws. Branch on `getName()` (a stable code such as `validation_error`, `rate_limit_exceeded`
 * or `timeout`; see ErrorName), not on the message.
 */
abstract class IsentException extends \RuntimeException
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly string $name,
        string $message,
        private readonly ?int $statusCode = null,
        private readonly ?string $requestId = null,
        private readonly array $headers = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The stable error code: one of the API's names (unknown future names are kept as sent) or a client-side one
     * (`missing_api_key`, `network_error`, `timeout`, `invalid_attachment`, `unknown_error`).
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * The HTTP status of the response; null when no response arrived.
     */
    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    /**
     * The platform's request id (`x-request-id`, else `x-vercel-id`), when there is a response.
     */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /**
     * The response headers (lowercase names), such as `retry-after` and the `ratelimit-*` headers; empty when no
     * response arrived.
     *
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }
}
