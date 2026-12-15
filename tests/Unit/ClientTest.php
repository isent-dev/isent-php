<?php

declare(strict_types=1);

namespace Isent\Tests\Unit;

use Http\Discovery\ClassDiscovery;
use Isent\Client;
use Isent\Exception\ErrorName;
use Isent\Exception\MissingApiKeyException;
use Isent\Internal\Http;
use Isent\Internal\Transport;
use Isent\Internal\Uuid;
use Isent\Resource;
use Isent\Tests\Support\MockHttpClient;
use Isent\Tests\Support\TestCase;
use Nyholm\Psr7\Factory\Psr17Factory;

final class ClientTest extends TestCase
{
    private const ENV = ['ISENT_API_KEY', 'ISENT_BASE_URL'];

    protected function setUp(): void
    {
        $this->clearEnv();
    }

    protected function tearDown(): void
    {
        $this->clearEnv();
    }

    private function clearEnv(): void
    {
        foreach (self::ENV as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);
        }
    }

    private static function http(Client $client): Http
    {
        $http = (new \ReflectionProperty(Resource\ApiResource::class, 'http'))->getValue($client->emails);
        self::assertInstanceOf(Http::class, $http);

        return $http;
    }

    public function testResources(): void
    {
        $client = new Client('is_test_key');

        self::assertInstanceOf(Resource\Emails::class, $client->emails);
        self::assertInstanceOf(Resource\ReceivedEmails::class, $client->receivedEmails);
        self::assertInstanceOf(Resource\ReceivedEmailAttachments::class, $client->receivedEmails->attachments);
        self::assertInstanceOf(Resource\Domains::class, $client->domains);
        self::assertInstanceOf(Resource\ApiKeys::class, $client->apiKeys);
        self::assertInstanceOf(Resource\Contacts::class, $client->contacts);
        self::assertInstanceOf(Resource\ContactTopics::class, $client->contacts->topics);
        self::assertInstanceOf(Resource\Segments::class, $client->segments);
        self::assertInstanceOf(Resource\SegmentContacts::class, $client->segments->contacts);
        self::assertInstanceOf(Resource\Topics::class, $client->topics);
        self::assertInstanceOf(Resource\Broadcasts::class, $client->broadcasts);
        self::assertInstanceOf(Resource\Templates::class, $client->templates);
        self::assertInstanceOf(Resource\Events::class, $client->events);
        self::assertInstanceOf(Resource\Webhooks::class, $client->webhooks);
        self::assertInstanceOf(Resource\WebhookDeliveries::class, $client->webhooks->deliveries);
        self::assertInstanceOf(Resource\Suppressions::class, $client->suppressions);
    }

    public function testDefaults(): void
    {
        $http = self::http(new Client('is_test_key'));

        self::assertSame('https://api.isent.dev/v1', $http->baseUrl);
        self::assertSame(30.0, $http->timeout);
        self::assertSame(2, $http->maxRetries);
        self::assertInstanceOf(\Psr\Http\Client\ClientInterface::class, $http->transport->client, 'discovered');
    }

    public function testWithoutAnHttpClientItSaysWhatToInstall(): void
    {
        // As in a project with no PSR-18 client or PSR-17 factory installed: discovery finds nothing.
        $strategies = [...ClassDiscovery::getStrategies()];
        ClassDiscovery::setStrategies([]);
        try {
            foreach ([[], ['httpClient' => new MockHttpClient()]] as $options) {
                try {
                    new Client('is_test_key', ...$options);
                    self::fail('expected a LogicException');
                } catch (\LogicException $error) {
                    self::assertStringContainsString('composer require guzzlehttp/guzzle', $error->getMessage());
                    self::assertInstanceOf(\Http\Discovery\Exception\NotFoundException::class, $error->getPrevious());
                }
            }
        } finally {
            ClassDiscovery::setStrategies($strategies);
        }
    }

    public function testTheKeyAndBaseUrlFromTheEnvironment(): void
    {
        putenv('ISENT_API_KEY=is_test_from_env');
        $_SERVER['ISENT_BASE_URL'] = 'http://127.0.0.1:4010/';
        $factory = new Psr17Factory();
        $mock = new MockHttpClient(self::json(200, ['object' => 'list', 'has_more' => false, 'data' => []]));

        (new Client(httpClient: $mock, requestFactory: $factory, streamFactory: $factory))->domains->list();

        self::assertSame('Bearer is_test_from_env', $mock->last()->getHeaderLine('authorization'));
        self::assertSame('http://127.0.0.1:4010/domains', (string) $mock->last()->getUri());
    }

    public function testTheArgumentWinsOverTheEnvironment(): void
    {
        $_ENV['ISENT_API_KEY'] = 'is_test_env';
        $http = self::http(new Client('is_test_arg', 'https://example.test/v1'));

        $key = (new \ReflectionProperty(Http::class, 'apiKey'))->getValue($http);
        self::assertSame('is_test_arg', $key);
        self::assertSame('https://example.test/v1', $http->baseUrl);
    }

    public function testAMissingKey(): void
    {
        foreach ([null, '', '  '] as $key) {
            try {
                new Client($key);
                self::fail('Expected missing_api_key');
            } catch (MissingApiKeyException $error) {
                self::assertSame(ErrorName::MISSING_API_KEY, $error->getName());
                self::assertNull($error->getStatusCode());
                self::assertStringContainsString('ISENT_API_KEY', $error->getMessage());
            }
        }
    }

    public function testValidatesOptions(): void
    {
        try {
            new Client('k', timeout: 0);
            self::fail('Expected an error');
        } catch (\InvalidArgumentException $error) {
            self::assertStringContainsString('timeout', $error->getMessage());
        }
        $this->expectExceptionMessage('maxRetries');
        new Client('k', maxRetries: -1);
    }

    public function testUuidV7(): void
    {
        $uuid = Uuid::v7(0x0189_0000_0000);
        self::assertSame('01890000-0000-7', substr($uuid, 0, 15));
        self::assertContains($uuid[19], ['8', '9', 'a', 'b']);
        self::assertNotSame(Uuid::v7(), Uuid::v7());
    }

    public function testTimeoutDetection(): void
    {
        self::assertTrue(Transport::isTimeout(new \RuntimeException('Idle timeout reached for "https://x".'), 0.1, 30));
        self::assertTrue(Transport::isTimeout(new \RuntimeException('Max duration was reached'), 0.1, 30));
        self::assertTrue(Transport::isTimeout(new \RuntimeException('anything'), 30.0, 30));
        self::assertFalse(Transport::isTimeout(new \RuntimeException('Connection refused'), 0.1, 30));
    }
}
