<?php

declare(strict_types=1);

namespace Isent\Resource;

use Isent\Exception\ApiException;
use Isent\Exception\ErrorName;
use Isent\Internal\Http;
use Isent\Internal\Json;
use Isent\Model\Collection;
use Isent\Model\Model;

/**
 * The shared plumbing of the API resources.
 *
 * Every method takes its request options last: `idempotency_key` (emails.send, emails.batch and events.send only;
 * one is generated otherwise), `timeout` (seconds, overriding the client's) and `headers` (extra request headers).
 *
 * @phpstan-type RequestOptions array{idempotency_key?: string, timeout?: int|float, headers?: array<string, string>}
 */
abstract class ApiResource
{
    /**
     * @internal
     */
    public function __construct(
        protected readonly Http $http,
    ) {}

    /**
     * @template T of Model
     *
     * @param class-string<T> $class
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     *
     * @return T
     */
    protected function model(string $class, string $method, string $path, array $query = [], mixed $body = null, bool $idempotent = false, array $options = []): Model
    {
        [$data, $response] = $this->http->request($method, $path, $query, $body, $idempotent, $options);

        return self::hydrate($response, $data, static fn(array $raw): Model => $class::fromArray($raw))->withLastResponse($response);
    }

    /**
     * @template T of Model
     *
     * @param class-string<T> $class
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     *
     * @return Collection<T>
     */
    protected function collection(string $class, string $method, string $path, array $query = [], mixed $body = null, array $options = []): Collection
    {
        [$data, $response] = $this->http->request($method, $path, $query, $body, false, $options);

        return self::hydrate($response, $data, static fn(array $raw): Collection => Collection::fromArray($raw, $class))->withLastResponse($response);
    }

    /**
     * Every item of a paginated list, page by page: `after` is the last id of the previous page, while `has_more`.
     *
     * @template T of Model
     *
     * @param class-string<T> $class
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     *
     * @return \Generator<int, T, mixed, void>
     */
    protected function paginate(string $class, string $path, array $query, array $options): \Generator
    {
        Http::options($options);
        for (;;) {
            $page = $this->collection($class, 'GET', $path, $query, null, $options);
            foreach ($page->data as $item) {
                yield $item;
            }
            $items = $page->data;
            $last = end($items);
            $id = $last === false ? null : ($last->toArray()['id'] ?? null);
            if (!$page->hasMore || !\is_string($id)) {
                return;
            }
            $query['after'] = $id;
        }
    }

    protected static function path(string $format, string ...$segments): string
    {
        return \sprintf($format, ...array_map(Http::segment(...), $segments));
    }

    /**
     * @template R
     *
     * @param \Closure(array<string, mixed>): R $build
     *
     * @return R
     */
    private static function hydrate(\Isent\ApiResponse $response, mixed $data, \Closure $build): mixed
    {
        $data = Json::fields($data);
        if ($data === null) {
            throw new ApiException(ErrorName::UNKNOWN_ERROR, 'The API answered without the expected JSON object.', $response->statusCode, $response->requestId(), $response->headers);
        }
        try {
            /** @var array<string, mixed> $data */
            return $build($data);
        } catch (\UnexpectedValueException $error) {
            throw new ApiException(ErrorName::UNKNOWN_ERROR, 'The API answered with a shape this SDK cannot read: ' . $error->getMessage(), $response->statusCode, $response->requestId(), $response->headers, $error);
        }
    }
}
