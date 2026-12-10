<?php

declare(strict_types=1);

namespace Isent\Tests\Support;

use Isent\Client;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected MockHttpClient $http;

    /** @var list<float> Seconds waited between retries. */
    protected array $waits = [];

    /**
     * A client over a mock HTTP client answering with $answers.
     */
    protected function client(ResponseInterface|\Throwable|\Closure ...$answers): Client
    {
        return $this->clientWith([], ...$answers);
    }

    /**
     * @param array{maxRetries?: int, timeout?: float, headers?: array<string, string>, baseUrl?: string} $options
     */
    protected function clientWith(array $options, ResponseInterface|\Throwable|\Closure ...$answers): Client
    {
        $this->http = new MockHttpClient(...$answers);
        $this->waits = [];
        $factory = new Psr17Factory();

        return new Client(
            apiKey: 'is_test_key',
            baseUrl: $options['baseUrl'] ?? 'https://api.test/v1',
            timeout: $options['timeout'] ?? 30.0,
            maxRetries: $options['maxRetries'] ?? 2,
            httpClient: $this->http,
            requestFactory: $factory,
            streamFactory: $factory,
            headers: $options['headers'] ?? [],
            sleep: function (float $seconds): void {
                $this->waits[] = $seconds;
            },
        );
    }

    /**
     * @param array<string, string> $headers
     */
    protected static function json(int $status, mixed $body, array $headers = []): ResponseInterface
    {
        return new Response($status, ['content-type' => 'application/json', ...$headers], json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, string> $headers
     */
    protected static function error(int $status, string $name, string $message = 'Nope.', array $headers = []): ResponseInterface
    {
        return self::json($status, ['statusCode' => $status, 'name' => $name, 'message' => $message], $headers);
    }

    /**
     * A sample instance of a component schema.
     *
     * @return array<string, mixed>
     */
    protected static function sample(string $schema): array
    {
        return Spec::arr(Spec::sample(['$ref' => '#/components/schemas/' . $schema]));
    }
}
