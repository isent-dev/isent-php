<?php

declare(strict_types=1);

namespace Isent\Internal;

use Isent\Model\Model;

/**
 * Reads typed fields out of decoded JSON. A required field that is missing or of the wrong type is an
 * UnexpectedValueException, which the client reports as an `unknown_error` (or a webhook's `invalid_payload`).
 * Integers are JSON integers; a digit string that fits in an int is read too (big integers decode as digit strings).
 *
 * @internal
 */
final class Data
{
    /**
     * @param array<array-key, mixed> $data
     * @param class-string $class The model being read, for error messages.
     */
    public function __construct(
        private readonly array $data,
        private readonly string $class,
    ) {}

    public function string(string $key): string
    {
        return $this->nullableString($key) ?? throw $this->missing($key, 'a string');
    }

    public function nullableString(string $key): ?string
    {
        $value = $this->data[$key] ?? null;
        if ($value === null || \is_string($value)) {
            return $value;
        }

        throw $this->invalid($key, 'a string');
    }

    public function int(string $key): int
    {
        return $this->nullableInt($key) ?? throw $this->missing($key, 'an integer');
    }

    public function nullableInt(string $key): ?int
    {
        $value = $this->data[$key] ?? null;
        if ($value === null || \is_int($value)) {
            return $value;
        }
        // A digit string (as big integers are decoded), when it fits in an int: never a rounded or clamped number.
        if (\is_string($value) && preg_match('/^-?\d+$/', $value) === 1 && filter_var($value, \FILTER_VALIDATE_INT) !== false) {
            return (int) $value;
        }
        if (\is_float($value) && floor($value) === $value && $value >= -9.2233720368547758E18 && $value < 9.2233720368547758E18) {
            return (int) $value;
        }

        throw $this->invalid($key, 'an integer');
    }

    public function bool(string $key): bool
    {
        return $this->nullableBool($key) ?? throw $this->missing($key, 'a boolean');
    }

    public function nullableBool(string $key): ?bool
    {
        $value = $this->data[$key] ?? null;
        if ($value === null || \is_bool($value)) {
            return $value;
        }

        throw $this->invalid($key, 'a boolean');
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        return $this->nullableStrings($key) ?? throw $this->missing($key, 'a list of strings');
    }

    /**
     * @return list<string>|null
     */
    public function nullableStrings(string $key): ?array
    {
        $value = $this->data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (\is_array($value) && array_is_list($value)) {
            $out = [];
            foreach ($value as $item) {
                if (!\is_string($item)) {
                    throw $this->invalid($key, 'a list of strings');
                }
                $out[] = $item;
            }

            return $out;
        }

        throw $this->invalid($key, 'a list of strings');
    }

    /**
     * @return array<string, string>
     */
    public function stringMap(string $key): array
    {
        $out = [];
        foreach ($this->map($key) as $name => $value) {
            if (!\is_string($value)) {
                throw $this->invalid($key, 'an object with string values');
            }
            $out[$name] = $value;
        }

        return $out;
    }

    /**
     * A free-form map, as plain PHP arrays (its keys as sent).
     *
     * @return array<string, mixed>
     */
    public function map(string $key): array
    {
        return $this->nullableMap($key) ?? throw $this->missing($key, 'an object');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function nullableMap(string $key): ?array
    {
        $value = $this->data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        $fields = Json::fields($value);
        if ($fields === null) {
            throw $this->invalid($key, 'an object');
        }

        /** @var array<string, mixed> */
        return Json::toPhp($fields);
    }

    /**
     * @template T of Model
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function model(string $key, string $class): Model
    {
        return $this->nullableModel($key, $class) ?? throw $this->missing($key, 'an object');
    }

    /**
     * @template T of Model
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    public function nullableModel(string $key, string $class): ?Model
    {
        $value = $this->data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        // One level only: the nested values stay as decoded, so the model's JSON is the API's.
        $fields = Json::fields($value) ?? throw $this->invalid($key, 'an object');

        /** @var array<string, mixed> $fields */
        return $class::fromArray($fields);
    }

    /**
     * @template T of Model
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function list(string $key, string $class): array
    {
        return $this->nullableList($key, $class) ?? throw $this->missing($key, 'a list');
    }

    /**
     * @template T of Model
     *
     * @param class-string<T> $class
     *
     * @return list<T>|null
     */
    public function nullableList(string $key, string $class): ?array
    {
        $value = $this->data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!\is_array($value) || !array_is_list($value)) {
            throw $this->invalid($key, 'a list');
        }
        $out = [];
        foreach ($value as $item) {
            $fields = Json::fields($item) ?? throw $this->invalid($key, 'a list of objects');
            /** @var array<string, mixed> $fields */
            $out[] = $class::fromArray($fields);
        }

        return $out;
    }

    private function missing(string $key, string $type): \UnexpectedValueException
    {
        $what = \array_key_exists($key, $this->data) ? 'is null' : 'is missing';

        return new \UnexpectedValueException(\sprintf('%s: `%s` %s; expected %s.', $this->name(), $key, $what, $type));
    }

    private function invalid(string $key, string $type): \UnexpectedValueException
    {
        return new \UnexpectedValueException(\sprintf('%s: `%s` is %s; expected %s.', $this->name(), $key, get_debug_type($this->data[$key]), $type));
    }

    private function name(): string
    {
        $parts = explode('\\', $this->class);

        return end($parts);
    }
}
