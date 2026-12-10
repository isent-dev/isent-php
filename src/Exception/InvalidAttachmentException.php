<?php

declare(strict_types=1);

namespace Isent\Exception;

/**
 * An attachment could not be read or downloaded before sending (`invalid_attachment`).
 */
final class InvalidAttachmentException extends IsentException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(ErrorName::INVALID_ATTACHMENT, $message, null, null, [], $previous);
    }
}
