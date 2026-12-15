<?php

declare(strict_types=1);

namespace Isent;

use Isent\Exception\ErrorName;
use Isent\Exception\InvalidAttachmentException;
use Isent\Exception\NetworkException;
use Isent\Internal\Http;
use Isent\Internal\ResponseTooLarge;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\StreamInterface;

/**
 * A file to attach to an email, read and base64-encoded when the email is sent:
 *
 *     'attachments' => [
 *         Attachment::fromPath('/path/to/invoice.pdf'),
 *         Attachment::fromContent($pdfBytes, 'invoice.pdf', 'application/pdf'),
 *         Attachment::fromStream(fopen('report.csv', 'rb')),
 *         Attachment::fromUrl('https://example.com/terms.pdf'),
 *     ]
 *
 * In an array, `['path' => ...]` and `['url' => ...]` work too, and `['content' => ...]` is sent as is (base64).
 * For an inline file set `contentId` (`content_id` in arrays) to a bare ID, such as `logo`, and use `cid:logo` in HTML.
 * A file that cannot be read or downloaded is an InvalidAttachmentException (`invalid_attachment`); a download
 * slower than the call's timeout is a NetworkException (`timeout`).
 */
final class Attachment
{
    private const PATH = 'path';
    private const BYTES = 'bytes';
    private const BASE64 = 'base64';
    private const STREAM = 'stream';
    private const URL = 'url';

    /** The API's limit for an email's attachments (3 MB): a download stops past it. */
    private const MAX_BYTES = 3 * 1024 * 1024;

    /** Redirects a download follows, each to http or https only. */
    private const MAX_REDIRECTS = 10;

    /**
     * @param resource|StreamInterface|string $source
     */
    private function __construct(
        private readonly string $kind,
        private readonly mixed $source,
        public readonly ?string $filename,
        public readonly ?string $contentType,
        public readonly ?string $contentId = null,
        private readonly bool $urlDerivedFilename = false,
    ) {}

    /**
     * @return array{kind: string, source: string, filename: ?string, contentType: ?string, contentId: ?string}
     */
    public function __debugInfo(): array
    {
        $raw = \is_string($this->source) ? $this->source : '';
        $source = match ($this->kind) {
            self::URL => self::shownUrl($raw),
            self::BYTES => \sprintf('<%d bytes>', \strlen($raw)),
            self::BASE64 => \sprintf('<%d base64 chars>', \strlen($raw)),
            self::STREAM => '<stream>',
            default => $raw,
        };

        return [
            'kind' => $this->kind,
            'source' => $source,
            'filename' => $this->urlDerivedFilename ? '[from-url]' : $this->filename,
            'contentType' => $this->contentType,
            'contentId' => $this->contentId,
        ];
    }

    /**
     * A file on disk. The filename defaults to the file's name; the API sets the MIME type from its extension when
     * `$contentType` is left out.
     */
    public static function fromPath(string $path, ?string $filename = null, ?string $contentType = null, ?string $contentId = null): self
    {
        return new self(self::PATH, $path, $filename ?? basename($path), $contentType, $contentId);
    }

    /**
     * Raw bytes, such as a PDF you generated.
     */
    public static function fromContent(string $bytes, string $filename, ?string $contentType = null, ?string $contentId = null): self
    {
        return new self(self::BYTES, $bytes, $filename, $contentType, $contentId);
    }

    /**
     * Content that is already base64-encoded.
     */
    public static function fromBase64(string $base64, string $filename, ?string $contentType = null, ?string $contentId = null): self
    {
        return new self(self::BASE64, $base64, $filename, $contentType, $contentId);
    }

    /**
     * A PHP stream resource or a PSR-7 stream, read to the end when sending. The filename defaults to the stream's
     * file name, when it has one.
     *
     * @param resource|StreamInterface $stream
     */
    public static function fromStream(mixed $stream, ?string $filename = null, ?string $contentType = null, ?string $contentId = null): self
    {
        if (!$stream instanceof StreamInterface && !\is_resource($stream)) {
            throw new InvalidAttachmentException(\sprintf('An attachment stream must be a resource or a PSR-7 stream, %s given.', get_debug_type($stream)));
        }
        $uri = $stream instanceof StreamInterface ? $stream->getMetadata('uri') : stream_get_meta_data($stream)['uri'] ?? null;
        if ($filename === null && \is_string($uri) && $uri !== '' && !str_starts_with($uri, 'php://')) {
            $filename = basename($uri);
        }

        return new self(self::STREAM, $stream, $filename, $contentType, $contentId);
    }

    /**
     * A file downloaded when the email is sent (with the client's HTTP client and the call's timeout). The filename
     * defaults to the URL's last path segment and the MIME type to the response's content-type.
     */
    public static function fromUrl(string $url, ?string $filename = null, ?string $contentType = null, ?string $contentId = null): self
    {
        $parts = parse_url($url);
        if (
            $parts === false
            || !isset($parts['scheme'], $parts['host'])
            || !\in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || (str_contains($parts['host'], '[') && !str_ends_with($parts['host'], ']'))
        ) {
            throw new InvalidAttachmentException(\sprintf('The attachment URL %s is not an absolute http(s) URL.', self::shownUrl($url)));
        }
        $urlDerived = false;
        if ($filename === null) {
            $last = basename(rawurldecode($parts['path'] ?? ''));
            $filename = $last === '' ? null : $last;
            $urlDerived = $filename !== null;
        }

        return new self(self::URL, $url, $filename, $contentType, $contentId, $urlDerived);
    }

    /**
     * Turns the `attachments` of send params into the API's shape (`filename`, base64 `content`, `content_type`, `content_id`).
     *
     * @internal
     *
     * @param array<array-key, mixed> $params
     *
     * @return array<array-key, mixed>
     */
    public static function encodeAll(array $params, Http $http, float $timeout): array
    {
        if (!isset($params['attachments'])) {
            return $params;
        }
        if (!\is_array($params['attachments'])) {
            throw new InvalidAttachmentException('attachments must be a list.');
        }
        $params['attachments'] = array_map(
            static fn(mixed $attachment): mixed => self::from($attachment)?->encode($http, $timeout) ?? $attachment,
            $params['attachments'],
        );

        return $params;
    }

    /**
     * @internal
     *
     * @return array{filename: string, content: string, content_type?: string, content_id?: string}
     */
    public function encode(Http $http, float $timeout): array
    {
        $contentType = $this->contentType;
        $filename = $this->filename;
        switch ($this->kind) {
            case self::PATH:
                $content = base64_encode($this->readPath((string) $this->source));
                break;
            case self::BYTES:
                $content = base64_encode((string) $this->source);
                break;
            case self::BASE64:
                $content = (string) $this->source;
                if (base64_decode($content, true) === false) {
                    throw new InvalidAttachmentException(\sprintf('The content of %s is not base64.', $filename ?? 'an attachment'));
                }
                break;
            case self::STREAM:
                $content = base64_encode($this->readStream());
                break;
            default:
                [$bytes, $type] = $this->download((string) $this->source, $http, $timeout);
                $content = base64_encode($bytes);
                $contentType ??= $type;
        }
        if ($filename === null || $filename === '') {
            throw new InvalidAttachmentException('An attachment needs a filename.');
        }
        $out = ['filename' => $filename, 'content' => $content];
        if ($contentType !== null && $contentType !== '') {
            $out['content_type'] = $contentType;
        }
        if ($this->contentId !== null) {
            $out['content_id'] = $this->contentId;
        }

        return $out;
    }

    /**
     * The Attachment for an array with `path` or `url`; null for one already in the API's shape (sent as is).
     */
    private static function from(mixed $attachment): ?self
    {
        if ($attachment instanceof self) {
            return $attachment;
        }
        if (!\is_array($attachment)) {
            throw new InvalidAttachmentException(\sprintf('An attachment must be an array or an %s, %s given.', self::class, get_debug_type($attachment)));
        }
        $filename = self::stringOrNull($attachment, 'filename');
        $contentType = self::stringOrNull($attachment, 'content_type');
        $contentId = self::stringOrNull($attachment, 'content_id');
        if (isset($attachment['path'])) {
            return self::fromPath(self::stringOrNull($attachment, 'path') ?? '', $filename, $contentType, $contentId);
        }
        if (isset($attachment['url'])) {
            return self::fromUrl(self::stringOrNull($attachment, 'url') ?? '', $filename, $contentType, $contentId);
        }
        $content = $attachment['content'] ?? null;
        if ($content instanceof StreamInterface || \is_resource($content)) {
            return self::fromStream($content, $filename, $contentType, $contentId);
        }
        if (!\is_string($content)) {
            throw new InvalidAttachmentException('An attachment needs content (base64), path or url.');
        }
        if ($filename === null || $filename === '') {
            throw new InvalidAttachmentException('An attachment needs a filename.');
        }
        if (base64_decode($content, true) === false) {
            throw new InvalidAttachmentException(\sprintf('The content of %s is not base64: use Attachment::fromContent() for raw bytes.', $filename));
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $attachment
     */
    private static function stringOrNull(array $attachment, string $key): ?string
    {
        $value = $attachment[$key] ?? null;
        if ($value !== null && !\is_string($value)) {
            throw new InvalidAttachmentException(\sprintf('The attachment\'s %s must be a string.', $key));
        }

        return $value;
    }

    private function readPath(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidAttachmentException(\sprintf('Could not read the attachment %s: no readable file there.', $path));
        }
        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            throw new InvalidAttachmentException(\sprintf('Could not read the attachment %s: %s', $path, error_get_last()['message'] ?? 'read failed'));
        }

        return $bytes;
    }

    private function readStream(): string
    {
        $stream = $this->source;
        try {
            if ($stream instanceof StreamInterface) {
                if ($stream->isSeekable()) {
                    $stream->rewind();
                }

                return $stream->getContents();
            }
            if (!\is_resource($stream)) {
                throw new InvalidAttachmentException('The attachment stream is closed.');
            }
            if (stream_get_meta_data($stream)['seekable']) {
                rewind($stream);
            }
            $bytes = @stream_get_contents($stream);
            if ($bytes === false) {
                throw new InvalidAttachmentException('Could not read the attachment stream: ' . (error_get_last()['message'] ?? 'read failed'));
            }

            return $bytes;
        } catch (\RuntimeException $error) {
            if ($error instanceof InvalidAttachmentException) {
                throw $error;
            }

            throw new InvalidAttachmentException('Could not read the attachment stream: ' . $error->getMessage(), $error);
        }
    }

    /**
     * Downloads the URL: redirects are followed here (at most MAX_REDIRECTS, only to http or https, never from https
     * to http), and the body is read up to the API's limit.
     *
     * @return array{string, ?string}
     */
    private function download(string $url, Http $http, float $timeout): array
    {
        $shown = self::shownUrl($url);
        $current = $url;
        for ($hops = 0; ; ++$hops) {
            $started = microtime(true);
            try {
                $request = $http->requestFactory->createRequest('GET', $current);
                $response = $http->transport->send($request, $timeout, self::MAX_BYTES);
            } catch (\Throwable $error) {
                for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
                    if ($cause instanceof ResponseTooLarge) {
                        throw self::tooLarge($url);
                    }
                }
                if ($error instanceof ClientExceptionInterface && \Isent\Internal\Transport::isTimeout($error, microtime(true) - $started, $timeout)) {
                    throw new NetworkException(ErrorName::TIMEOUT, \sprintf('Downloading the attachment %s took over %s s.', $shown, Http::seconds($timeout)));
                }

                throw new InvalidAttachmentException(\sprintf('Could not fetch the attachment %s.', $shown));
            }
            try {
                $status = self::validStatus($response->getStatusCode());
                $location = $response->getHeaderLine('location');
            } catch (\Throwable) {
                throw new InvalidAttachmentException(\sprintf('Could not fetch the attachment %s.', $shown));
            }
            if ($status === null) {
                throw new InvalidAttachmentException(\sprintf('Could not fetch the attachment %s.', $shown));
            }
            if ($status >= 300 && $status < 400 && $location !== '') {
                $current = self::redirect($url, $current, $location, $hops);

                continue;
            }
            if ($status < 200 || $status >= 300) {
                throw new InvalidAttachmentException(\sprintf('Could not fetch the attachment %s: HTTP %d.', $shown, $status));
            }
            try {
                $declared = $response->getHeaderLine('content-length');
                $rawType = $response->getHeaderLine('content-type');
                $body = $response->getBody();
            } catch (\Throwable) {
                throw new InvalidAttachmentException(\sprintf('Could not fetch the attachment %s.', $shown));
            }
            if (ctype_digit($declared) && (int) $declared > self::MAX_BYTES) {
                throw self::tooLarge($url);
            }
            $type = trim(explode(';', $rawType)[0]);

            return [self::readCapped($body, $url, $shown), $type === '' ? null : $type];
        }
    }

    /**
     * The next URL of a download's redirect, checked.
     */
    private static function redirect(string $url, string $current, string $location, int $hops): string
    {
        $shown = self::shownUrl($url);
        if ($hops >= self::MAX_REDIRECTS) {
            throw new InvalidAttachmentException(\sprintf('Could not fetch the attachment %s: more than %d redirects.', $shown, self::MAX_REDIRECTS));
        }
        $next = self::resolve($current, $location);
        $scheme = strtolower((string) parse_url($next, \PHP_URL_SCHEME));
        $from = strtolower((string) parse_url($current, \PHP_URL_SCHEME));
        if (!\in_array($scheme, ['http', 'https'], true) || parse_url($next, \PHP_URL_HOST) === null || ($from === 'https' && $scheme === 'http')) {
            $where = $scheme !== '' ? "{$scheme}:" : 'an invalid URL';
            throw new InvalidAttachmentException(\sprintf('Could not fetch the attachment %s: it redirects to %s, which is not followed.', $shown, $where));
        }

        return $next;
    }

    /**
     * A Location header made absolute against the URL that answered it (RFC 3986, section 5.2). The fragment is
     * dropped: it is never sent.
     */
    private static function resolve(string $base, string $location): string
    {
        $ref = self::split($location);
        $from = self::split($base);
        if ($ref['scheme'] !== null) {
            [$scheme, $authority, $path, $query] = [$ref['scheme'], $ref['authority'], self::removeDots($ref['path']), $ref['query']];
        } else {
            $scheme = $from['scheme'];
            if ($ref['authority'] !== null) {
                [$authority, $path, $query] = [$ref['authority'], self::removeDots($ref['path']), $ref['query']];
            } else {
                $authority = $from['authority'];
                if ($ref['path'] === '') {
                    $path = $from['path'];
                    $query = $ref['query'] ?? $from['query'];
                } else {
                    if (str_starts_with($ref['path'], '/')) {
                        $path = self::removeDots($ref['path']);
                    } elseif ($from['authority'] !== null && $from['path'] === '') {
                        $path = self::removeDots('/' . $ref['path']);
                    } else {
                        $path = self::removeDots(substr($from['path'], 0, (int) strrpos($from['path'], '/') + 1) . $ref['path']);
                    }
                    $query = $ref['query'];
                }
            }
        }

        return ($scheme === null ? '' : $scheme . ':')
            . ($authority === null ? '' : '//' . $authority)
            . $path
            . ($query === null ? '' : '?' . $query);
    }

    /**
     * A URI reference's parts (RFC 3986, appendix B); null for a part that is absent.
     *
     * @return array{scheme: ?string, authority: ?string, path: string, query: ?string}
     */
    private static function split(string $uri): array
    {
        preg_match('~^(?:([^:/?#]+):)?(?://([^/?#]*))?([^?#]*)(?:\?([^#]*))?~', $uri, $m, \PREG_UNMATCHED_AS_NULL);

        return ['scheme' => $m[1] ?? null, 'authority' => $m[2] ?? null, 'path' => $m[3] ?? '', 'query' => $m[4] ?? null];
    }

    /**
     * RFC 3986's remove_dot_segments (section 5.2.4).
     */
    private static function removeDots(string $path): string
    {
        $out = [];
        while ($path !== '') {
            if (str_starts_with($path, '../')) {
                $path = substr($path, 3);
            } elseif (str_starts_with($path, './')) {
                $path = substr($path, 2);
            } elseif (str_starts_with($path, '/./')) {
                $path = substr($path, 2);
            } elseif ($path === '/.') {
                $path = '/';
            } elseif (str_starts_with($path, '/../') || $path === '/..') {
                $path = '/' . substr($path, $path === '/..' ? 3 : 4);
                array_pop($out);
            } elseif ($path === '.' || $path === '..') {
                $path = '';
            } else {
                $next = strpos($path, '/', 1);
                $segment = $next === false ? $path : substr($path, 0, $next);
                $out[] = $segment;
                $path = $next === false ? '' : substr($path, $next);
            }
        }

        return implode('', $out);
    }

    /**
     * Format a URL as origin-only (omitting userinfo, path, query string and fragment) so URL credentials never enter errors.
     */
    public static function shownUrl(string $url): string
    {
        $parts = parse_url($url);
        if (
            $parts === false
            || !isset($parts['scheme'], $parts['host'])
            || !\in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || (str_contains($parts['host'], '[') && !str_ends_with($parts['host'], ']'))
        ) {
            return '<invalid-url>';
        }
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return strtolower($parts['scheme']) . '://' . $parts['host'] . $port;
    }

    private static function validStatus(mixed $raw): ?int
    {
        return \is_int($raw) && $raw >= 100 && $raw <= 999 ? $raw : null;
    }

    private static function tooLarge(string $url): InvalidAttachmentException
    {
        return new InvalidAttachmentException(\sprintf("The attachment %s is larger than 3 MB, the API's limit for an email's attachments.", self::shownUrl($url)));
    }

    /**
     * The body, read in chunks until it ends or passes MAX_BYTES.
     */
    private static function readCapped(StreamInterface $body, string $url, string $shown): string
    {
        $bytes = '';
        $exceeded = false;
        try {
            while (!$body->eof()) {
                $chunk = $body->read(65_536);
                if ($chunk === '') {
                    break;
                }
                $bytes .= $chunk;
                if (\strlen($bytes) > self::MAX_BYTES) {
                    $exceeded = true;
                    $body->close();

                    break;
                }
            }
        } catch (\Throwable $error) {
            if ($exceeded) {
                throw self::tooLarge($url);
            }
            for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof ResponseTooLarge) {
                    throw self::tooLarge($url);
                }
            }

            throw new InvalidAttachmentException(\sprintf('Could not read the attachment %s.', $shown));
        }
        if ($exceeded) {
            throw self::tooLarge($url);
        }

        return $bytes;
    }
}
