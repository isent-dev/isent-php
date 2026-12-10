<?php

declare(strict_types=1);

namespace Isent\Tests\Unit\Integration;

use Illuminate\Mail\Mailer;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Isent\Client;
use Isent\Internal\Http;
use Isent\Laravel\IsentServiceProvider;
use Isent\Symfony\Mailer\IsentApiTransport;
use Isent\Tests\Support\MockHttpClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Orchestra\Testbench\TestCase;

final class LaravelTest extends TestCase
{
    private MockHttpClient $http;

    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [IsentServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        Config::set('services.isent.key', 'is_test_laravel');
        Config::set('mail.default', 'isent');
        Config::set('mail.from', ['address' => 'hello@mail.acme.com', 'name' => 'Acme']);
    }

    private function fakeApi(): void
    {
        $this->http = new MockHttpClient(new Response(200, ['content-type' => 'application/json'], '{"id":"em_9"}'));
        $factory = new Psr17Factory();
        $this->app?->instance(Client::class, new Client(apiKey: 'is_test_laravel', baseUrl: 'https://api.test/v1', httpClient: $this->http, requestFactory: $factory, streamFactory: $factory));
    }

    private static function transport(string $name): object
    {
        $mailer = Mail::mailer($name);
        self::assertInstanceOf(Mailer::class, $mailer);

        return $mailer->getSymfonyTransport();
    }

    public function testRegistersTheClient(): void
    {
        $client = $this->app?->make(Client::class);
        self::assertInstanceOf(Client::class, $client);
        self::assertSame($client, $this->app?->make('isent'));
    }

    public function testAddsTheMailer(): void
    {
        self::assertSame(['transport' => 'isent'], Config::get('mail.mailers.isent'));
        self::assertInstanceOf(IsentApiTransport::class, self::transport('isent'));
    }

    public function testSendsMailThroughIsent(): void
    {
        $this->fakeApi();

        Mail::raw('Thanks for signing up.', static function (Message $message): void {
            $message->to('amira@example.com')->subject('Welcome');
        });

        $body = json_decode((string) $this->http->last()->getBody(), true);
        self::assertIsArray($body);
        self::assertSame('"Acme" <hello@mail.acme.com>', $body['from']);
        self::assertSame(['amira@example.com'], $body['to']);
        self::assertSame('Welcome', $body['subject']);
        self::assertSame('Thanks for signing up.', $body['text']);
        self::assertSame('Bearer is_test_laravel', $this->http->last()->getHeaderLine('authorization'));
    }

    public function testCcAndBccAreSent(): void
    {
        $this->fakeApi();

        Mail::raw('Hi', static function (Message $message): void {
            $message->to('amira@example.com')->cc('cc@example.com')->bcc('bcc@example.com')->subject('Hi');
        });

        $body = json_decode((string) $this->http->last()->getBody(), true);
        self::assertIsArray($body);
        self::assertSame(['amira@example.com'], $body['to']);
        self::assertSame(['cc@example.com'], $body['cc']);
        self::assertSame(['bcc@example.com'], $body['bcc']);
    }

    public function testAlwaysToReachesOnlyThatAddress(): void
    {
        $this->fakeApi();
        Mail::alwaysTo('sandbox@acme.com');

        Mail::raw('Hi', static function (Message $message): void {
            $message->to('amira@example.com')->cc('cc@example.com')->bcc('bcc@example.com')->subject('Hi');
        });

        $body = json_decode((string) $this->http->last()->getBody(), true);
        self::assertIsArray($body);
        self::assertSame(['sandbox@acme.com'], $body['to']);
        self::assertArrayNotHasKey('cc', $body);
        self::assertArrayNotHasKey('bcc', $body);
    }

    public function testAMailerMayHaveItsOwnKey(): void
    {
        Config::set('mail.mailers.marketing', ['transport' => 'isent', 'key' => 'is_test_marketing']);
        $transport = self::transport('marketing');
        self::assertInstanceOf(IsentApiTransport::class, $transport);

        $client = (new \ReflectionProperty(IsentApiTransport::class, 'client'))->getValue($transport);
        self::assertInstanceOf(Client::class, $client);
        self::assertNotSame($this->app?->make(Client::class), $client);
    }

    /**
     * @return array{string, string}
     */
    private static function keyAndUrl(object $transport): array
    {
        self::assertInstanceOf(IsentApiTransport::class, $transport);
        $client = (new \ReflectionProperty(IsentApiTransport::class, 'client'))->getValue($transport);
        self::assertInstanceOf(Client::class, $client);
        $http = (new \ReflectionProperty(Client::class, 'http'))->getValue($client);
        self::assertInstanceOf(Http::class, $http);
        $key = (new \ReflectionProperty(Http::class, 'apiKey'))->getValue($http);
        self::assertIsString($key);

        return [$key, $http->baseUrl];
    }

    public function testAMailerMayHaveItsOwnBaseUrl(): void
    {
        Config::set('services.isent.base_url', 'https://services.test/v1');
        Config::set('mail.mailers.eu', ['transport' => 'isent', 'base_url' => 'https://eu.test/v1']);
        Config::set('mail.mailers.marketing', ['transport' => 'isent', 'key' => 'is_test_marketing']);

        self::assertSame(['is_test_laravel', 'https://eu.test/v1'], self::keyAndUrl(self::transport('eu')), 'the global key with the mailer URL');
        self::assertSame(['is_test_marketing', 'https://services.test/v1'], self::keyAndUrl(self::transport('marketing')), 'the mailer key with the global URL');
        self::assertSame(['is_test_laravel', 'https://services.test/v1'], self::keyAndUrl(self::transport('isent')));
    }
}
