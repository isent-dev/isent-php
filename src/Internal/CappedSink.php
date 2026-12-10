<?php

declare(strict_types=1);

namespace Isent\Internal;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Message\StreamInterface;

/**
 * Guzzle's sink for a download that may not pass a size. A write past it writes nothing: Guzzle's cURL handler hands
 * the short write back to cURL, which stops the transfer (an exception thrown from Guzzle's `progress` callback does
 * not), and its stream handler stops copying.
 *
 * @internal
 */
final class CappedSink implements StreamInterface
{
    use StreamDecoratorTrait;

    private int $written = 0;

    private bool $overflowed = false;

    public function __construct(
        private readonly StreamInterface $stream,
        private readonly int $maxBytes,
    ) {}

    public function write(string $string): int
    {
        if ($this->written + \strlen($string) > $this->maxBytes) {
            $this->overflowed = true;

            return 0;
        }
        $this->written += \strlen($string);

        return $this->stream->write($string);
    }

    /**
     * Whether a write went past the size.
     */
    public function overflowed(): bool
    {
        return $this->overflowed;
    }
}
