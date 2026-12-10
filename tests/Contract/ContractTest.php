<?php

declare(strict_types=1);

namespace Isent\Tests\Contract;

use GuzzleHttp\Client as Guzzle;
use Isent\Client;
use Isent\Exception\IsentException;
use Isent\Model\Collection;
use Isent\Model\Model;
use Isent\Tests\Support\RecordingClient;
use Isent\Tests\Support\Spec;
use Isent\Tests\Unit\SpecCoverageTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the shared scenarios (tests/Contract/scenarios.json) against a Prism mock of openapi/isent.openapi.json.
 * Prism validates every request against the contract and answers from its schemas.
 *
 * Set ISENT_CONTRACT_URL to use a running mock; otherwise this starts one from the workspace's locked
 * node_modules/.bin/prism on a free port.
 */
final class ContractTest extends TestCase
{
    /** @var resource|null */
    private static $prism = null;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        $url = getenv('ISENT_CONTRACT_URL');
        if (\is_string($url) && $url !== '') {
            self::$baseUrl = rtrim($url, '/');

            return;
        }
        self::$baseUrl = self::startPrism();
    }

    public static function tearDownAfterClass(): void
    {
        if (\is_resource(self::$prism)) {
            $status = proc_get_status(self::$prism);
            // End the whole Prism process group.
            if ($status['running'] && \function_exists('posix_kill')) {
                @posix_kill(-$status['pid'], 15);
            }
            proc_terminate(self::$prism);
            proc_close(self::$prism);
            self::$prism = null;
        }
    }

    private static function startPrism(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $port = (int) substr($name, (int) strrpos($name, ':') + 1);

        $root = Spec::root();
        $spec = $root . '/openapi/isent.openapi.json';
        $localPrism = $root . '/scripts/prism/node_modules/.bin/prism';
        $prismBin = is_file($localPrism) && is_executable($localPrism) ? $localPrism : null;
        if ($prismBin === null) {
            self::fail('No Prism mock: run `bun install --frozen-lockfile --ignore-scripts` in scripts/prism or set ISENT_CONTRACT_URL.');
        }
        $runner = escapeshellarg($prismBin);
        $command = \sprintf('exec setsid %s mock --host 127.0.0.1 --port %d %s 2>&1', $runner, $port, escapeshellarg($spec));
        if (!str_contains((string) shell_exec('command -v setsid'), 'setsid')) {
            $command = str_replace('exec setsid ', 'exec ', $command);
        }
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process, 'Could not start Prism');
        self::$prism = $process;
        stream_set_blocking($pipes[1], false);

        $log = '';
        $deadline = microtime(true) + 180;
        while (microtime(true) < $deadline) {
            $log .= (string) stream_get_contents($pipes[1]);
            if (str_contains($log, 'Prism is listening')) {
                return 'http://127.0.0.1:' . $port;
            }
            if (!proc_get_status($process)['running']) {
                break;
            }
            usleep(100_000);
        }
        self::tearDownAfterClass();
        self::fail("Prism did not start:\n" . $log);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function scenarios(): iterable
    {
        foreach (Spec::arr(Spec::json('tests/Contract/scenarios.json')['scenarios']) as $scenario) {
            $scenario = Spec::arr($scenario);
            yield Spec::str($scenario['name']) => [$scenario];
        }
    }

    /**
     * @param array<string, mixed> $scenario
     */
    #[DataProvider('scenarios')]
    public function testScenario(array $scenario): void
    {
        $options = Spec::arr($scenario['options'] ?? []);
        $expect = Spec::arr($scenario['expect']);
        $recorder = new RecordingClient(new Guzzle());
        $client = new Client(
            apiKey: 'is_test_contract',
            baseUrl: self::$baseUrl,
            maxRetries: Spec::int($options['max_retries'] ?? 0),
            httpClient: $recorder,
            sleep: static function (float $seconds): void {},
        );

        $operationId = Spec::str($scenario['operation']);
        $entry = Spec::operations()[$operationId];
        [$target, $method] = SpecCoverageTest::method($client, $operationId);
        $args = [];
        preg_match_all('/\{([^}]+)\}/', $entry['path'], $params);
        foreach ($params[1] as $param) {
            $value = Spec::arr($scenario['path'] ?? [])[$param] ?? null;
            self::assertIsString($value, "missing path parameter {$param}");
            $args[] = $value;
        }
        $operation = $entry['operation'];
        $hasQuery = array_filter(Spec::arr($operation['parameters'] ?? []), static fn(mixed $p): bool => Spec::arr($p)['in'] === 'query') !== [];
        if (isset($operation['requestBody'])) {
            $args[] = $scenario['body'] ?? [];
        } elseif ($hasQuery) {
            $args[] = $scenario['query'] ?? [];
        }
        $args[] = array_filter([
            'idempotency_key' => $options['idempotency_key'] ?? null,
            'headers' => $options['headers'] ?? null,
        ], static fn(mixed $v): bool => $v !== null);

        if (isset($scenario['paginate'])) {
            $pages = Spec::int(Spec::arr($scenario['paginate'])['pages']);
            $ids = [];
            $iterate = [$target, 'iterate'];
            self::assertIsCallable($iterate);
            $iterator = $iterate(...$args);
            self::assertInstanceOf(\Generator::class, $iterator);
            foreach ($iterator as $item) {
                self::assertInstanceOf(Model::class, $item);
                $ids[] = $item->toArray()['id'];
                if (\count($recorder->exchanges) >= $pages) {
                    break;
                }
            }
            self::assertCount(Spec::int($expect['attempts'] ?? $pages), $recorder->exchanges);
            foreach ($recorder->exchanges as $i => $exchange) {
                self::assertSame($expect['status'], $exchange['status']);
                if ($i > 0) {
                    self::assertSame(end($ids), $exchange['query']['after'] ?? null, 'after is the last id of the previous page');
                }
                self::assertSame(Spec::str(Spec::arr($scenario['query'] ?? [])['limit']), $exchange['query']['limit'] ?? null);
            }

            return;
        }

        if (($expect['rejected'] ?? false) === true) {
            // Refused before sending: InvalidArgumentException, and no request.
            $call = [$target, $method];
            self::assertIsCallable($call);
            try {
                $call(...$args);
                self::fail('Expected an InvalidArgumentException.');
            } catch (\InvalidArgumentException) {
            }
            self::assertCount(Spec::int($expect['attempts'] ?? 0), $recorder->exchanges);

            return;
        }

        $result = null;
        $error = null;
        try {
            $call = [$target, $method];
            self::assertIsCallable($call);
            $result = $call(...$args);
        } catch (IsentException $caught) {
            $error = $caught;
        }

        $final = end($recorder->exchanges);
        self::assertNotFalse($final, 'a request was sent');
        self::assertSame($expect['status'], $final['status']);
        self::assertCount(Spec::int($expect['attempts'] ?? 1), $recorder->exchanges);

        if (isset($expect['error'])) {
            $want = Spec::arr($expect['error']);
            self::assertNotNull($error, 'an error was thrown');
            if ($want['name'] === '$api_error') {
                self::assertContains($error->getName(), \Isent\Exception\ErrorName::API);
            } else {
                self::assertSame($want['name'], $error->getName());
            }
            if (isset($want['status_code'])) {
                self::assertSame($want['status_code'], $error->getStatusCode());
            }
            $headers = $error->getHeaders();
        } else {
            self::assertNull($error, $error?->getMessage() ?? '');
            self::assertTrue($result instanceof Model || $result instanceof Collection);
            $data = $result->toArray();
            foreach ((array) ($expect['data_keys'] ?? []) as $key) {
                self::assertArrayHasKey(Spec::str($key), $data);
            }
            $headers = $result->getLastResponse()->headers ?? [];
        }

        self::assertHeaders(Spec::arr($expect['request_headers'] ?? []), $final['headers']);
        if (\array_key_exists('request_body', $expect)) {
            self::assertEquals($expect['request_body'], $final['body']);
        }
        self::assertHeaders(Spec::arr($expect['response_headers'] ?? []), $headers);
        if (\count($recorder->exchanges) > 1) {
            $keys = array_unique(array_map(static fn(array $e): string => $e['headers']['idempotency-key'] ?? '', $recorder->exchanges));
            self::assertCount(1, $keys, 'retries reuse the Idempotency-Key');
        }
    }

    /**
     * @param array<string, mixed> $expected
     * @param array<string, string> $actual
     */
    private static function assertHeaders(array $expected, array $actual): void
    {
        foreach ($expected as $name => $value) {
            $got = $actual[strtolower($name)] ?? null;
            match ($value) {
                '$present' => self::assertNotNull($got, "{$name} is present"),
                '$absent' => self::assertNull($got, "{$name} is absent"),
                default => self::assertSame($value, $got, $name),
            };
        }
    }
}
