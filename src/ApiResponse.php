<?php

declare(strict_types=1);

namespace Isent;

/**
 * The HTTP response an object came from: `$email->getLastResponse()`. Header names are lowercase.
 */
final class ApiResponse
{
    /**
     * @param array<string, string> $headers Lowercase names; repeated headers are joined with ", ".
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly array $headers,
    ) {}

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * The platform's request id (`x-request-id`, else `x-vercel-id`): quote it when you contact support.
     */
    public function requestId(): ?string
    {
        return $this->header('x-request-id') ?? $this->header('x-vercel-id');
    }

    /**
     * True when the API answered with the stored response of an earlier request with the same Idempotency-Key.
     */
    public function idempotentReplayed(): bool
    {
        return $this->header('idempotent-replayed') === 'true';
    }

    /**
     * Requests allowed per second for this API key (`ratelimit-limit`).
     */
    public function rateLimitLimit(): ?int
    {
        return $this->intHeader('ratelimit-limit');
    }

    /**
     * Requests left in the current window (`ratelimit-remaining`).
     */
    public function rateLimitRemaining(): ?int
    {
        return $this->intHeader('ratelimit-remaining');
    }

    /**
     * Seconds until the window resets (`ratelimit-reset`).
     */
    public function rateLimitReset(): ?int
    {
        return $this->intHeader('ratelimit-reset');
    }

    private function intHeader(string $name): ?int
    {
        $value = $this->header($name);

        return $value !== null && preg_match('/^\s*\d+\s*$/', $value) === 1 ? (int) $value : null;
    }
}
