<?php

declare(strict_types=1);

namespace Isent\Exception;

/**
 * No API key was passed and ISENT_API_KEY is not set (`missing_api_key`).
 */
final class MissingApiKeyException extends IsentException
{
    public function __construct(string $message)
    {
        parent::__construct(ErrorName::MISSING_API_KEY, $message);
    }
}
