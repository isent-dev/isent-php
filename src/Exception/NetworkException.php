<?php

declare(strict_types=1);

namespace Isent\Exception;

/**
 * No answer arrived: the connection failed (`network_error`) or took longer than the timeout (`timeout`). Retried
 * automatically when the request is safe to repeat.
 */
final class NetworkException extends IsentException
{
    public function __construct(string $name, string $message, ?\Throwable $previous = null)
    {
        parent::__construct($name, $message, null, null, [], $previous);
    }
}
