<?php

declare(strict_types=1);

namespace Isent\Model;

use Isent\ApiResponse;
use Isent\Internal\Json;

/**
 * An object the API returned. Its public readonly properties are the fields, in camelCase; `toArray()` gives it back
 * as the API sent it (snake_case keys, unknown fields included).
 */
abstract class Model implements \JsonSerializable
{
    /** @var array<string, mixed>|null */
    private ?array $raw = null;

    private ?ApiResponse $lastResponse = null;

    /**
     * Builds the object from the API's JSON (wire names).
     *
     * @param array<string, mixed> $data
     */
    abstract public static function fromArray(array $data): static;

    /**
     * The object as the API sent it, as plain PHP arrays: snake_case keys, including fields this SDK version does not
     * know yet. PHP arrays cannot tell `{}` from `[]`: `json_encode()` the object itself for the exact JSON.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->raw === null) {
            return self::fromProperties($this);
        }

        /** @var array<string, mixed> */
        return Json::toPhp($this->raw);
    }

    /**
     * The JSON the API sent (empty objects stay `{}`).
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->raw ?? self::fromProperties($this);
    }

    /**
     * The HTTP response this object came from (status, headers such as rate limits and `idempotent-replayed`, request
     * id). Null for objects nested in another one, and for objects you build yourself.
     */
    public function getLastResponse(): ?ApiResponse
    {
        return $this->lastResponse;
    }

    /**
     * A copy carrying the HTTP response it came from.
     *
     * @internal
     */
    public function withLastResponse(ApiResponse $response): static
    {
        $copy = clone $this;
        $copy->lastResponse = $response;

        return $copy;
    }

    /**
     * What var_dump() and print_r() show of a model holding a secret: its fields with the named ones replaced by
     * "[redacted]", and the response. The property, toArray() and json_encode() keep the real value.
     *
     * @param list<string> $secrets Property names.
     *
     * @return array<string, mixed>
     */
    protected function redactedDebugInfo(array $secrets): array
    {
        $out = [];
        foreach ((new \ReflectionObject($this))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $name = $property->getName();
            $out[$name] = \in_array($name, $secrets, true) ? '[redacted]' : $property->getValue($this);
        }
        $out['lastResponse'] = $this->lastResponse;

        return $out;
    }

    /**
     * Keeps the wire data next to the typed object.
     *
     * @template T of Model
     *
     * @param T $model
     * @param array<string, mixed> $raw
     *
     * @return T
     */
    protected static function attach(self $model, array $raw): self
    {
        $model->raw = $raw;

        return $model;
    }

    /**
     * The wire shape of an object built in code rather than from the API.
     *
     * @return array<string, mixed>
     */
    private static function fromProperties(self $model): array
    {
        $out = [];
        foreach ((new \ReflectionObject($model))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $key = strtolower((string) preg_replace('/[A-Z]/', '_$0', $property->getName()));
            $out[$key] = self::plain($property->getValue($model));
        }

        return $out;
    }

    private static function plain(mixed $value): mixed
    {
        if ($value instanceof self) {
            return $value->toArray();
        }
        if (\is_array($value)) {
            return array_map(self::plain(...), $value);
        }

        return $value;
    }
}
