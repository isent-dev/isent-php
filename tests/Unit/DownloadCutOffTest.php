<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Isent\Client;
use Isent\Exception\ErrorName;
use Isent\Exception\IsentException;
use Isent\Tests\Support\LocalServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * Against a real socket, an attachment download past 3 MB stops there, not when the call's timeout runs out.
 */
final class DownloadCutOffTest extends TestCase
{
    private const TIMEOUT = 30.0;

    private static ?LocalServer $server = null;

    public static function setUpBeforeClass(): void
    {
        self::$server = new LocalServer(__DIR__ . '/../Support/server/downloads.php');
    }

    public static function tearDownAfterClass(): void
    {
        self::$server?->stop();
        self::$server = null;
    }

    /**
     * @return iterable<string, array{\Closure(): ClientInterface, string}>
     */
    public static function cases(): iterable
    {
        $guzzle = static fn(): ClientInterface => new \GuzzleHttp\Client();
        $symfony = static fn(): ClientInterface => new Psr18Client(HttpClient::create());
        yield 'Guzzle, no length' => [$guzzle, '/endless.bin'];
        yield 'Guzzle, declared length' => [$guzzle, '/declared.bin'];
        yield 'Symfony HttpClient, no length' => [$symfony, '/endless.bin'];
        yield 'Symfony HttpClient, declared length' => [$symfony, '/declared.bin'];
    }

    /**
     * @param \Closure(): ClientInterface $http
     */
    #[DataProvider('cases')]
    public function testTheDownloadStopsPastTheLimitWellBeforeTheTimeout(\Closure $http, string $path): void
    {
        $url = (self::$server ?? throw new \LogicException('no server'))->url;
        $client = new Client('is_test_key', $url . '/v1', timeout: self::TIMEOUT, maxRetries: 0, httpClient: $http());
        $started = microtime(true);
        try {
            $client->emails->send(['from' => 'a@acme.com', 'to' => 'b@example.com', 'subject' => 'x', 'attachments' => [['url' => $url . $path]]]);
            self::fail('Expected invalid_attachment.');
        } catch (IsentException $error) {
            self::assertSame(ErrorName::INVALID_ATTACHMENT, $error->getName(), $error->getMessage());
            self::assertStringContainsString('larger than 3 MB', $error->getMessage());
        }
        self::assertLessThan(10.0, microtime(true) - $started, 'the transfer is cut off, not left to the timeout');
    }
}
