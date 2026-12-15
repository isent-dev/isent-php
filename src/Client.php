<?php

declare(strict_types=1);

namespace Isent;

use Http\Discovery\Exception\NotFoundException;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Isent\Exception\MissingApiKeyException;
use Isent\Internal\Http;
use Isent\Internal\Transport;
use Isent\Resource\ApiKeys;
use Isent\Resource\Broadcasts;
use Isent\Resource\Contacts;
use Isent\Resource\Domains;
use Isent\Resource\Emails;
use Isent\Resource\Events;
use Isent\Resource\ReceivedEmails;
use Isent\Resource\Segments;
use Isent\Resource\Suppressions;
use Isent\Resource\Templates;
use Isent\Resource\Topics;
use Isent\Resource\Webhooks;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * The isent API client.
 *
 *     $isent = new Isent\Client('is_live_...'); // or set ISENT_API_KEY and call new Isent\Client()
 *     $email = $isent->emails->send([
 *         'from' => 'Acme <hello@mail.acme.com>',
 *         'to' => 'amira@example.com',
 *         'subject' => 'Welcome to Acme',
 *         'html' => '<p>Thanks for signing up.</p>',
 *     ]);
 *     echo $email->id;
 *
 * Errors are thrown as Isent\Exception\IsentException subclasses.
 */
final class Client
{
    public const VERSION = '1.0.1'; // x-release-please-version
    public const DEFAULT_BASE_URL = 'https://api.isent.dev/v1';

    public readonly Emails $emails;
    public readonly ReceivedEmails $receivedEmails;
    public readonly Domains $domains;
    public readonly ApiKeys $apiKeys;
    public readonly Contacts $contacts;
    public readonly Segments $segments;
    public readonly Topics $topics;
    public readonly Broadcasts $broadcasts;
    public readonly Templates $templates;
    public readonly Events $events;
    public readonly Webhooks $webhooks;
    public readonly Suppressions $suppressions;

    private readonly Http $http;

    /**
     * @param string|null $apiKey An `is_live_` or `is_test_` key. Default: the ISENT_API_KEY environment variable.
     * @param string|null $baseUrl Default: the ISENT_BASE_URL environment variable, else https://api.isent.dev/v1.
     * @param float $timeout Seconds per attempt (applied to Guzzle and Symfony HttpClient; other PSR-18 clients use
     *                       their own timeout settings).
     * @param int $maxRetries Retries after the first attempt, for GETs and idempotent sends only.
     * @param ClientInterface|null $httpClient Any PSR-18 client. Because this client also fetches attachment URLs,
     *                                         never configure default credentials or Authorization headers on any
     *                                         injected client (including Guzzle and Symfony HttpClient), and disable
     *                                         automatic redirects on non-Guzzle/Symfony clients (Guzzle and Symfony
     *                                         HttpClient have automatic redirects disabled per request). Default: one
     *                                         found with php-http/discovery.
     * @param array<string, string> $headers Sent with every request.
     * @param (\Closure(float): void)|null $sleep Waits between retries, in seconds. Default usleep(); for tests.
     *
     * @throws MissingApiKeyException when there is no API key.
     * @throws \InvalidArgumentException when the timeout or maxRetries is out of range.
     */
    public function __construct(
        #[\SensitiveParameter]
        ?string $apiKey = null,
        ?string $baseUrl = null,
        float $timeout = 30.0,
        int $maxRetries = 2,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        array $headers = [],
        ?\Closure $sleep = null,
    ) {
        $key = self::nonBlank($apiKey) ?? self::env('ISENT_API_KEY');
        if ($key === null) {
            throw new MissingApiKeyException('Missing API key. Pass it to new Isent\Client($apiKey) or set the ISENT_API_KEY environment variable.');
        }
        if ($timeout <= 0) {
            throw new \InvalidArgumentException('timeout must be a positive number of seconds.');
        }
        if ($maxRetries < 0) {
            throw new \InvalidArgumentException('maxRetries must be 0 or more.');
        }
        try {
            $httpClient ??= Psr18ClientDiscovery::find();
            $requestFactory ??= Psr17FactoryDiscovery::findRequestFactory();
            $streamFactory ??= Psr17FactoryDiscovery::findStreamFactory();
        } catch (NotFoundException $error) {
            throw new \LogicException('No PSR-18 HTTP client or PSR-17 factory found. Install one (composer require guzzlehttp/guzzle, or symfony/http-client with nyholm/psr7), or pass httpClient, requestFactory and streamFactory.', 0, $error);
        }

        $http = new Http(
            apiKey: $key,
            baseUrl: rtrim(self::nonBlank($baseUrl) ?? self::env('ISENT_BASE_URL') ?? self::DEFAULT_BASE_URL, '/'),
            timeout: $timeout,
            maxRetries: $maxRetries,
            transport: new Transport($httpClient),
            requestFactory: $requestFactory,
            streamFactory: $streamFactory,
            headers: $headers,
            sleep: $sleep,
        );
        $this->http = $http;
        $this->emails = new Emails($http);
        $this->receivedEmails = new ReceivedEmails($http);
        $this->domains = new Domains($http);
        $this->apiKeys = new ApiKeys($http);
        $this->contacts = new Contacts($http);
        $this->segments = new Segments($http);
        $this->topics = new Topics($http);
        $this->broadcasts = new Broadcasts($http);
        $this->templates = new Templates($http);
        $this->events = new Events($http);
        $this->webhooks = new Webhooks($http);
        $this->suppressions = new Suppressions($http);
    }

    /**
     * What var_dump() and print_r() show: the settings, with the API key redacted.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return $this->http->__debugInfo();
    }

    /**
     * Reads an environment variable from $_SERVER, $_ENV (where dotenv loaders put it) or getenv().
     */
    private static function env(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return \is_string($value) ? self::nonBlank($value) : null;
    }

    private static function nonBlank(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }
}
