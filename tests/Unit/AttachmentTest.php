<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Attachment;
use Isent\Exception\ErrorName;
use Isent\Exception\IsentException;
use Isent\Tests\Support\NetworkError;
use Isent\Tests\Support\TestCase;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

final class AttachmentTest extends TestCase
{
    private const EMAIL = ['from' => 'a@acme.com', 'to' => 'b@example.com', 'subject' => 'Files'];

    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/isent-attachment-' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($this->file, 'hello');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    /**
     * @param list<mixed> $attachments
     *
     * @return list<array<string, string>>
     */
    private function send(array $attachments): array
    {
        $client = $this->client(self::json(200, ['id' => 'em_1']));
        // @phpstan-ignore argument.type
        $client->emails->send(self::EMAIL + ['attachments' => $attachments]);
        $body = $this->http->lastBody();
        self::assertIsArray($body);

        /** @var list<array<string, string>> */
        return $body['attachments'];
    }

    public function testEveryKindIsSentAsBase64(): void
    {
        $resource = fopen('php://memory', 'r+');
        self::assertIsResource($resource);
        fwrite($resource, 'from a resource');

        $sent = $this->send([
            Attachment::fromPath($this->file),
            Attachment::fromPath($this->file, 'notes.md', 'text/markdown'),
            Attachment::fromContent("%PDF-\x00\xff", 'invoice.pdf', 'application/pdf'),
            Attachment::fromBase64('aGVsbG8=', 'hello.txt'),
            Attachment::fromStream($resource, 'resource.txt'),
            Attachment::fromStream(Stream::create('psr-7 stream'), 'psr7.txt', 'text/plain'),
            ['filename' => 'raw.txt', 'content' => 'aGk=', 'content_type' => 'text/plain'],
            ['path' => $this->file],
            ['content' => Stream::create('array stream'), 'filename' => 'array.txt'],
        ]);

        self::assertSame([
            ['filename' => basename($this->file), 'content' => 'aGVsbG8='],
            ['filename' => 'notes.md', 'content' => 'aGVsbG8=', 'content_type' => 'text/markdown'],
            ['filename' => 'invoice.pdf', 'content' => base64_encode("%PDF-\x00\xff"), 'content_type' => 'application/pdf'],
            ['filename' => 'hello.txt', 'content' => 'aGVsbG8='],
            ['filename' => 'resource.txt', 'content' => base64_encode('from a resource')],
            ['filename' => 'psr7.txt', 'content' => base64_encode('psr-7 stream'), 'content_type' => 'text/plain'],
            ['filename' => 'raw.txt', 'content' => 'aGk=', 'content_type' => 'text/plain'],
            ['filename' => basename($this->file), 'content' => 'aGVsbG8='],
            ['filename' => 'array.txt', 'content' => base64_encode('array stream')],
        ], $sent);
    }

    public function testInlineContentIdsAreForwardedForFilesBytesStreamsAndBase64(): void
    {
        $sent = $this->send([
            Attachment::fromContent('A', 'logo.png', 'image/png', 'logo@example.com'),
            Attachment::fromBase64('Qg==', 'banner.png', contentId: 'banner'),
            Attachment::fromPath($this->file, contentId: 'local'),
            Attachment::fromStream(Stream::create('C'), 'stream.txt', contentId: 'stream'),
            ['filename' => 'raw.txt', 'content' => 'RA==', 'content_id' => 'raw'],
            ['path' => $this->file, 'content_id' => 'path'],
            ['filename' => 'stream2.txt', 'content' => Stream::create('E'), 'content_id' => 'other'],
            Attachment::fromContent('F', 'ordinary.txt'),
        ]);

        self::assertSame(['logo@example.com', 'banner', 'local', 'stream', 'raw', 'path', 'other'], array_column($sent, 'content_id'));
        self::assertSame(['filename' => 'logo.png', 'content' => 'QQ==', 'content_type' => 'image/png', 'content_id' => 'logo@example.com'], $sent[0]);
        self::assertArrayNotHasKey('content_id', $sent[7]);
    }

    public function testInlineUrlKeepsContentIdAndMimeType(): void
    {
        $client = $this->client(
            new Response(200, ['content-type' => 'image/png'], 'A'),
            new Response(200, ['content-type' => 'image/png'], 'B'),
            self::json(200, ['id' => 'em_1']),
        );
        $client->emails->send(self::EMAIL + [
            'html' => '<img src="cid:logo"><img src="cid:banner">',
            'attachments' => [
                Attachment::fromUrl('https://files.example.com/logo.png', contentId: 'logo'),
                ['url' => 'https://files.example.com/banner.png', 'content_id' => 'banner'],
            ],
        ]);

        $body = $this->http->lastBody();
        self::assertIsArray($body);
        self::assertSame('<img src="cid:logo"><img src="cid:banner">', $body['html']);
        self::assertSame([
            ['filename' => 'logo.png', 'content' => 'QQ==', 'content_type' => 'image/png', 'content_id' => 'logo'],
            ['filename' => 'banner.png', 'content' => 'Qg==', 'content_type' => 'image/png', 'content_id' => 'banner'],
        ], $body['attachments']);
    }

    public function testAFileStreamNamesItself(): void
    {
        $stream = fopen($this->file, 'rb');
        self::assertIsResource($stream);
        $attachment = Attachment::fromStream($stream);
        self::assertSame(basename($this->file), $attachment->filename);
        self::assertNull(Attachment::fromStream(Stream::create('x'))->filename);
    }

    public function testDownloadsAUrlWithTheCallsTimeout(): void
    {
        $download = static fn(RequestInterface $r): Response => new Response(200, ['content-type' => 'application/pdf; charset=binary'], 'PDF');
        $client = $this->client(
            $download,
            $download,
            self::json(200, ['id' => 'em_1']),
        );
        $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl('https://files.example.com/docs/terms%20v2.pdf'), ['url' => 'https://files.example.com/x', 'filename' => 'x.pdf', 'content_type' => 'application/x-pdf']]], ['timeout' => 5]);

        self::assertSame('GET', $this->http->requests[0]->getMethod());
        self::assertSame('https://files.example.com/docs/terms%20v2.pdf', (string) $this->http->requests[0]->getUri());
        self::assertFalse($this->http->requests[0]->hasHeader('authorization'), 'the API key is not sent to other hosts');
        $body = $this->http->lastBody();
        self::assertIsArray($body);
        self::assertSame([
            ['filename' => 'terms v2.pdf', 'content' => base64_encode('PDF'), 'content_type' => 'application/pdf'],
            ['filename' => 'x.pdf', 'content' => base64_encode('PDF'), 'content_type' => 'application/x-pdf'],
        ], $body['attachments']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function notInABatch(): iterable
    {
        yield 'an attachment' => [['attachments' => [Attachment::fromUrl('https://files.test/a.pdf')]], 'Email 1: attachments is not supported in a batch'];
        yield 'an inline attachment' => [['attachments' => [Attachment::fromContent('A', 'logo.png', contentId: 'logo')]], 'Email 1: attachments'];
        yield 'an attachment array' => [['attachments' => [['url' => 'https://files.test/a.pdf']]], 'Email 1: attachments'];
        yield 'scheduling' => [['scheduled_at' => 'in 1 hour'], 'Email 1: scheduled_at is not supported in a batch'];
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[DataProvider('notInABatch')]
    public function testABatchRefusesAttachmentsAndSchedulingBeforeAnyRequest(array $extra, string $message): void
    {
        $client = $this->client(self::json(200, ['data' => [['id' => 'em_1']]]));
        try {
            // @phpstan-ignore argument.type
            $client->emails->batch([self::EMAIL, self::EMAIL + $extra]);
            self::fail('Expected an InvalidArgumentException.');
        } catch (\InvalidArgumentException $error) {
            self::assertStringContainsString($message, $error->getMessage());
        }
        self::assertSame([], $this->http->requests, 'nothing downloaded or sent');
    }

    public function testABatchTakesAnEmptyAttachmentList(): void
    {
        $client = $this->client(self::json(200, ['data' => [['id' => 'em_1']]]));
        $client->emails->batch([self::EMAIL + ['attachments' => [], 'scheduled_at' => null]]);
        self::assertCount(1, $this->http->requests);
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function invalid(): iterable
    {
        yield 'missing file' => [static fn() => Attachment::fromPath('/nope/missing.pdf'), 'Could not read the attachment /nope/missing.pdf'];
        yield 'relative url' => [static fn() => Attachment::fromUrl('/files/a.pdf'), 'not an absolute http(s) URL'];
        yield 'ftp url' => [static fn() => Attachment::fromUrl('ftp://example.com/a.pdf'), 'not an absolute http(s) URL'];
        // @phpstan-ignore argument.type
        yield 'not a stream' => [static fn() => Attachment::fromStream('text'), 'must be a resource or a PSR-7 stream'];
        yield 'no source' => [static fn() => ['filename' => 'a.txt'], 'needs content (base64), path or url'];
        yield 'no filename' => [static fn() => ['content' => 'aGk='], 'needs a filename'];
        yield 'stream without a name' => [static fn() => Attachment::fromStream(Stream::create('x')), 'needs a filename'];
        yield 'scalar' => [static fn() => 'file.pdf', 'must be an array or an Isent\Attachment'];
        yield 'bad content id type' => [static fn() => ['filename' => 'a.txt', 'content' => 'QQ==', 'content_id' => 42], "The attachment's content_id must be a string"];
        yield 'bad field' => [static fn() => ['path' => 42], "The attachment's path must be a string"];
        yield 'closed stream' => [static function () {
            $stream = fopen('php://memory', 'r');
            self::assertIsResource($stream);
            $attachment = Attachment::fromStream($stream, 'a.txt');
            fclose($stream);

            return $attachment;
        }, 'The attachment stream is closed'];
        yield 'unreadable psr-7 stream' => [static function () {
            $stream = Stream::create('x');
            $attachment = Attachment::fromStream($stream, 'a.txt');
            $stream->close();

            return $attachment;
        }, 'Could not read the attachment stream'];
    }

    #[DataProvider('invalid')]
    public function testInvalidAttachments(\Closure $make, string $message): void
    {
        $this->client();
        try {
            $this->send([$make()]);
            self::fail('Expected an invalid_attachment error.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
            self::assertNull($error->getStatusCode());
            self::assertStringContainsString($message, $error->getMessage());
        }
        self::assertCount(0, $this->http->requests, 'nothing is sent');
    }

    public function testAttachmentsMustBeAList(): void
    {
        $this->expectExceptionMessage('attachments must be a list');
        // @phpstan-ignore argument.type
        $this->client()->emails->send(self::EMAIL + ['attachments' => 'a.pdf']);
    }

    public function testAFailedDownloadIsAnInvalidAttachment(): void
    {
        $client = $this->client(new Response(404));
        try {
            $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl('https://files.example.com/a.pdf')]]);
            self::fail('Expected an error.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
            self::assertStringContainsString('HTTP 404', $error->getMessage());
        }

        $request = new \Nyholm\Psr7\Request('GET', 'https://files.example.com/a.pdf');
        $client = $this->client(new NetworkError('Could not resolve host', $request));
        try {
            $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl('https://files.example.com/a.pdf')]]);
            self::fail('Expected an error.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
        }
    }

    public function testFollowsRedirectsToHttpAndHttpsOnly(): void
    {
        $client = $this->client(
            new Response(302, ['location' => '/b/c.pdf']),
            new Response(301, ['location' => 'd.pdf']),
            new Response(302, ['location' => '?sig=abc']),
            new Response(302, ['location' => '../x/./f.pdf#part']),
            new Response(302, ['location' => '#top']),
            new Response(307, ['location' => '//cdn.example.com/e.pdf']),
            new Response(200, [], 'PDF'),
            self::json(200, ['id' => 'em_1']),
        );
        $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl('https://user@files.example.com/a.pdf')]]);
        self::assertSame([
            'https://user@files.example.com/a.pdf',
            'https://user@files.example.com/b/c.pdf',
            'https://user@files.example.com/b/d.pdf',
            'https://user@files.example.com/b/d.pdf?sig=abc',
            'https://user@files.example.com/x/f.pdf',
            'https://user@files.example.com/x/f.pdf',
            'https://cdn.example.com/e.pdf',
            'https://api.test/v1/emails',
        ], array_map(static fn(RequestInterface $r): string => (string) $r->getUri(), $this->http->requests));
        $body = $this->http->lastBody();
        self::assertIsArray($body);
        self::assertSame([['filename' => 'a.pdf', 'content' => base64_encode('PDF')]], $body['attachments']);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedRedirects(): iterable
    {
        yield 'another scheme' => ['https://files.example.com/a.pdf', 'file:///etc/passwd', 'redirects to file:'];
        yield 'https to http' => ['https://files.example.com/a.pdf', 'http://files.example.com/a.pdf', 'redirects to http:'];
    }

    #[DataProvider('refusedRedirects')]
    public function testRefusesSomeRedirects(string $url, string $location, string $message): void
    {
        $client = $this->client(new Response(302, ['location' => $location]));
        try {
            $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl($url)]]);
            self::fail('Expected an error.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
            self::assertStringContainsString($message, $error->getMessage());
        }
        self::assertCount(1, $this->http->requests);
    }

    public function testStopsAfterTenRedirects(): void
    {
        $client = $this->client(...array_fill(0, 11, new Response(302, ['location' => '/again'])));
        $this->expectExceptionMessage('more than 10 redirects');
        try {
            $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl('http://files.example.com/a.pdf')]]);
        } finally {
            self::assertCount(11, $this->http->requests);
        }
    }

    public function testStopsReadingPastTheApiLimit(): void
    {
        $limit = 3 * 1024 * 1024;
        $big = fopen('php://temp', 'w+b');
        self::assertIsResource($big);
        fwrite($big, str_repeat("\0", $limit + 1));
        rewind($big);
        $client = $this->client(
            new Response(200, [], Stream::create($big)),
            new Response(200, ['content-length' => (string) ($limit + 1)], 'x'),
            new Response(200, [], str_repeat("\0", $limit)),
            self::json(200, ['id' => 'em_1']),
        );
        foreach (['https://files.example.com/big.bin', 'https://files.example.com/declared.bin'] as $url) {
            try {
                $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl($url)]]);
                self::fail('Expected an error.');
            } catch (IsentException $error) {
                self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
                self::assertSame("The attachment https://files.example.com is larger than 3 MB, the API's limit for an email's attachments.", $error->getMessage());
            }
        }
        $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl('https://files.example.com/ok.bin')]]);
        self::assertCount(4, $this->http->requests);
    }

    public function testASlowDownloadIsATimeout(): void
    {
        $request = new \Nyholm\Psr7\Request('GET', 'https://files.example.com/a.pdf');
        $client = $this->client(new NetworkError('Operation timed out', $request));
        try {
            $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl('https://files.example.com/a.pdf')]], ['timeout' => 1.5]);
            self::fail('Expected an error.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::TIMEOUT, $error->getName());
            self::assertStringContainsString('took over 1.5 s', $error->getMessage());
        }
        self::assertCount(1, $this->http->requests, 'the email is not sent');
    }

    public function testDownloadErrorsRedactSignedQueryUserInfoPathAndFragment(): void
    {
        $signed = 'https://user:pass@files.example.com/dl/tok_path_secret/a.pdf?X-Amz-Signature=secret_sig#frag';
        $request = new \Nyholm\Psr7\Request('GET', $signed);
        $brokenResponse = new class ($signed) implements \Psr\Http\Message\ResponseInterface {
            public function __construct(private readonly string $signed) {}

            public function getProtocolVersion(): string
            {
                return '1.1';
            }

            public function withProtocolVersion(string $version): \Psr\Http\Message\MessageInterface
            {
                return $this;
            }

            public function getHeaders(): array
            {
                return [];
            }

            public function hasHeader(string $name): bool
            {
                return false;
            }

            public function getHeader(string $name): array
            {
                return [];
            }

            public function getHeaderLine(string $name): string
            {
                throw new \RuntimeException("Header accessor leaked {$this->signed}");
            }

            public function withHeader(string $name, $value): \Psr\Http\Message\MessageInterface
            {
                return $this;
            }

            public function withAddedHeader(string $name, $value): \Psr\Http\Message\MessageInterface
            {
                return $this;
            }

            public function withoutHeader(string $name): \Psr\Http\Message\MessageInterface
            {
                return $this;
            }

            public function getBody(): \Psr\Http\Message\StreamInterface
            {
                throw new \RuntimeException("Body accessor leaked {$this->signed}");
            }

            public function withBody(\Psr\Http\Message\StreamInterface $body): \Psr\Http\Message\MessageInterface
            {
                return $this;
            }

            public function getStatusCode(): int
            {
                return 200;
            }

            public function withStatus(int $code, string $reasonPhrase = ''): \Psr\Http\Message\ResponseInterface
            {
                return $this;
            }

            public function getReasonPhrase(): string
            {
                return 'OK';
            }
        };
        $client = $this->client(
            new Response(403),
            new NetworkError("Failed fetching {$signed}", $request),
            static fn(): Response => throw new \InvalidArgumentException("Rejected URI {$signed}"),
            static fn(): Response => throw new \Isent\Exception\InvalidAttachmentException("Transport leaked {$signed}", new \RuntimeException($signed)),
            $brokenResponse,
        );
        for ($i = 0; $i < 5; ++$i) {
            try {
                $client->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl($signed)]]);
                self::fail('Expected an error.');
            } catch (IsentException $error) {
                self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName());
                self::assertNull($error->getPrevious());
                self::assertStringContainsString('https://files.example.com', $error->getMessage());
                self::assertStringNotContainsString('tok_path_secret', $error->getMessage());
                self::assertStringNotContainsString('/a.pdf', $error->getMessage());
                self::assertStringNotContainsString('secret_sig', $error->getMessage());
                self::assertStringNotContainsString('user:pass', $error->getMessage());
                self::assertStringNotContainsString('#frag', $error->getMessage());
            }
        }
        foreach (['ftp://user:pass@files.example.com/a.pdf?sig=secret_sig', 'http://user:pass@[::1?sig=secret_sig'] as $bad) {
            try {
                Attachment::fromUrl($bad);
                self::fail('Expected an error.');
            } catch (IsentException $error) {
                self::assertStringContainsString('<invalid-url>', $error->getMessage());
                self::assertStringNotContainsString('files.example.com', $error->getMessage());
                self::assertStringNotContainsString('user:pass', $error->getMessage());
                self::assertStringNotContainsString('secret_sig', $error->getMessage());
                self::assertNull($error->getPrevious());
            }
        }

        foreach ([99, 1000] as $outOfRangeStatus) {
            $badStatusResponse = new class ($outOfRangeStatus) implements \Psr\Http\Message\ResponseInterface {
                public function __construct(private readonly int $code) {}

                public function getProtocolVersion(): string
                {
                    return '1.1';
                }

                public function withProtocolVersion(string $version): \Psr\Http\Message\MessageInterface
                {
                    return $this;
                }

                public function getHeaders(): array
                {
                    return [];
                }

                public function hasHeader(string $name): bool
                {
                    return false;
                }

                public function getHeader(string $name): array
                {
                    return [];
                }

                public function getHeaderLine(string $name): string
                {
                    return '';
                }

                public function withHeader(string $name, $value): \Psr\Http\Message\MessageInterface
                {
                    return $this;
                }

                public function withAddedHeader(string $name, $value): \Psr\Http\Message\MessageInterface
                {
                    return $this;
                }

                public function withoutHeader(string $name): \Psr\Http\Message\MessageInterface
                {
                    return $this;
                }

                public function getBody(): \Psr\Http\Message\StreamInterface
                {
                    return Stream::create('');
                }

                public function withBody(\Psr\Http\Message\StreamInterface $body): \Psr\Http\Message\MessageInterface
                {
                    return $this;
                }

                public function getStatusCode(): int
                {
                    return $this->code;
                }

                public function withStatus(int $code, string $reasonPhrase = ''): \Psr\Http\Message\ResponseInterface
                {
                    return $this;
                }

                public function getReasonPhrase(): string
                {
                    return '';
                }
            };
            $statusClient = $this->client($badStatusResponse);
            try {
                $statusClient->emails->send(self::EMAIL + ['attachments' => [Attachment::fromUrl($signed)]]);
                self::fail('Expected an error.');
            } catch (IsentException $error) {
                self::assertSame('Could not fetch the attachment https://files.example.com.', $error->getMessage());
            }
        }

        $finalTokenUrl = 'https://user:pass@files.example.com/dl/tok_final_segment?X-Amz-Signature=secret_sig#frag';
        $debugAtt = Attachment::fromUrl($finalTokenUrl);
        self::assertSame('tok_final_segment', $debugAtt->filename);
        $printed = print_r($debugAtt, true);
        ob_start();
        var_dump($debugAtt);
        $dumped = (string) ob_get_clean();
        foreach ([$printed, $dumped] as $dbg) {
            self::assertStringContainsString('https://files.example.com', $dbg);
            self::assertStringContainsString('[from-url]', $dbg);
            self::assertStringNotContainsString('tok_final_segment', $dbg);
            self::assertStringNotContainsString('secret_sig', $dbg);
            self::assertStringNotContainsString('user:pass', $dbg);
            self::assertStringNotContainsString('#frag', $dbg);
        }

        $namedUrlAtt = Attachment::fromUrl($finalTokenUrl, 'invoice.pdf');
        $namedPrinted = print_r($namedUrlAtt, true);
        self::assertStringContainsString('invoice.pdf', $namedPrinted);
        self::assertStringNotContainsString('tok_final_segment', $namedPrinted);
        self::assertStringNotContainsString('secret_sig', $namedPrinted);

        $bytesPrinted = print_r(Attachment::fromContent('top_secret_bytes', 'secret.txt'), true);
        self::assertStringContainsString('<16 bytes>', $bytesPrinted);
        self::assertStringNotContainsString('top_secret_bytes', $bytesPrinted);
    }

    public function testSmokeMailboxConformanceVectors(): void
    {
        $prev = getenv('ISENT_SMOKE_LOAD_ONLY');
        putenv('ISENT_SMOKE_LOAD_ONLY=1');
        try {
            require_once \dirname(__DIR__, 2) . '/examples/smoke.php';
            $vectors = \Isent\Tests\Support\Spec::list(\Isent\Tests\Support\Spec::json('tests/Contract/smoke-mailbox-vectors.json'));
            self::assertNotEmpty($vectors);
            foreach ($vectors as $rawEntry) {
                $entry = \Isent\Tests\Support\Spec::arr($rawEntry);
                $input = \Isent\Tests\Support\Spec::str($entry['input'] ?? null);
                $expected = \Isent\Tests\Support\Spec::str($entry['expected'] ?? null);
                self::assertSame($expected, \smokeExtractMailbox($input), $input);
            }
            $listVectors = \Isent\Tests\Support\Spec::list(\Isent\Tests\Support\Spec::json('tests/Contract/smoke-recipient-list-vectors.json'));
            self::assertNotEmpty($listVectors);
            foreach ($listVectors as $rawListEntry) {
                $listEntry = \Isent\Tests\Support\Spec::arr($rawListEntry);
                $recipients = \Isent\Tests\Support\Spec::list($listEntry['recipients'] ?? null);
                $to = \Isent\Tests\Support\Spec::str($listEntry['to'] ?? null);
                $expectedBool = (bool) ($listEntry['expected'] ?? false);
                self::assertSame($expectedBool, \smokeHasExpectedRecipient($recipients, $to), json_encode($listEntry) ?: $to);
            }
            self::assertFalse(\smokeHasExpectedRecipient(['smoke@example.com', 42], 'smoke@example.com'));
            self::assertFalse(\smokeHasExpectedRecipient([42, 'smoke@example.com'], 'smoke@example.com'));
            self::assertFalse(\smokeHasExpectedRecipient([null, 'smoke@example.com'], 'smoke@example.com'));
            self::assertFalse(\smokeHasExpectedRecipient(['smoke@example.com', null], 'smoke@example.com'));
            self::assertFalse(\smokeHasExpectedRecipient('smoke@example.com', 'smoke@example.com'));
        } finally {
            putenv($prev === false ? 'ISENT_SMOKE_LOAD_ONLY' : 'ISENT_SMOKE_LOAD_ONLY=' . $prev);
        }
    }
}
