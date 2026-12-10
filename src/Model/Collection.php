<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\ApiResponse;
use Isent\Internal\Data;
use Isent\Internal\Json;

/**
 * A list the API returned: one page, newest first, for paginated lists (`hasMore` says whether more follow), and
 * every item for the others. Iterating it walks this page only; the resources' `iterate()` methods walk every page.
 *
 * @template T of Model
 *
 * @implements \IteratorAggregate<int, T>
 */
final class Collection implements \IteratorAggregate, \Countable, \JsonSerializable
{
    /** @var array<string, mixed> */
    private array $raw = [];

    private ?ApiResponse $lastResponse = null;

    /**
     * @param list<T> $data
     */
    public function __construct(
        /** Always "list". */
        public readonly string $object,
        /** More items follow: pass the last item's id as `after` (or use `iterate()`). */
        public readonly bool $hasMore,
        public readonly array $data,
    ) {}

    /**
     * @template U of Model
     *
     * @param array<string, mixed> $data
     * @param class-string<U> $class
     *
     * @return self<U>
     */
    public static function fromArray(array $data, string $class): self
    {
        $d = new Data($data, self::class);
        $list = new self(
            object: $d->string('object'),
            hasMore: $d->bool('has_more'),
            data: $d->list('data', $class),
        );
        $list->raw = $data;

        return $list;
    }

    /**
     * @return \ArrayIterator<int, T>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->data);
    }

    public function count(): int
    {
        return \count($this->data);
    }

    /**
     * The list as the API sent it (snake_case keys).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->raw !== []) {
            /** @var array<string, mixed> */
            return Json::toPhp($this->raw);
        }

        return [
            'object' => $this->object,
            'has_more' => $this->hasMore,
            'data' => array_map(static fn(Model $item): array => $item->toArray(), $this->data),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->raw !== [] ? $this->raw : $this->toArray();
    }

    /**
     * The HTTP response this list came from (status, headers, request id).
     */
    public function getLastResponse(): ?ApiResponse
    {
        return $this->lastResponse;
    }

    /**
     * @internal
     *
     * @return self<T>
     */
    public function withLastResponse(ApiResponse $response): self
    {
        $copy = clone $this;
        $copy->lastResponse = $response;

        return $copy;
    }
}
