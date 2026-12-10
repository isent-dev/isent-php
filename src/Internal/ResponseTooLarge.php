<?php

declare(strict_types=1);

namespace Isent\Internal;

/**
 * A download passed the size it may have; thrown from the HTTP client's progress callback to stop it.
 *
 * @internal
 */
final class ResponseTooLarge extends \RuntimeException {}
