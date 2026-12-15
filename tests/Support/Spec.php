<?php

declare(strict_types=1);

namespace Isent\Tests\Support;

/**
 * The repository's shared contract: the OpenAPI document and the contract fixtures, read from ../../ (never copied).
 */
final class Spec
{
    /** @var array<string, mixed>|null */
    private static ?array $document = null;

    public static function root(): string
    {
        return \dirname(__DIR__, 2);
    }

    /**
     * @return array<string, mixed>
     */
    public static function document(): array
    {
        return self::$document ??= self::json('openapi/isent.openapi.json');
    }

    /**
     * @return array<string, mixed>
     */
    public static function json(string $path): array
    {
        $text = file_get_contents(self::root() . '/' . $path);
        if ($text === false) {
            throw new \RuntimeException('Cannot read ' . $path);
        }
        $data = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($data)) {
            throw new \RuntimeException($path . ' is not a JSON object');
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function schema(string $name): array
    {
        return self::arr(self::arr(self::arr(self::document()['components'] ?? null)['schemas'] ?? null)[$name] ?? null);
    }

    /**
     * @return array<string, array{method: string, path: string, operation: array<string, mixed>}>
     */
    public static function operations(): array
    {
        $out = [];
        foreach (self::arr(self::document()['paths'] ?? null) as $path => $item) {
            foreach (self::arr($item) as $method => $operation) {
                $operation = self::arr($operation);
                $id = $operation['operationId'] ?? null;
                if (\is_string($id)) {
                    $out[$id] = ['method' => strtoupper((string) $method), 'path' => (string) $path, 'operation' => $operation];
                }
            }
        }

        return $out;
    }

    /**
     * Follows `$ref`s to the schema itself.
     *
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    public static function resolve(array $schema): array
    {
        while (\is_string($schema['$ref'] ?? null)) {
            $parts = explode('/', $schema['$ref']);
            $schema = self::schema((string) end($parts));
        }

        return $schema;
    }

    /**
     * A full example of a schema: every property, non-null values, one item per list.
     *
     * @param array<string, mixed> $schema
     */
    public static function sample(array $schema): mixed
    {
        $schema = self::resolve($schema);
        if (\array_key_exists('const', $schema)) {
            return $schema['const'];
        }
        if (isset($schema['enum']) && \is_array($schema['enum'])) {
            return $schema['enum'][0];
        }
        if (isset($schema['anyOf']) && \is_array($schema['anyOf'])) {
            foreach ($schema['anyOf'] as $option) {
                $option = self::arr($option);
                if (($option['type'] ?? null) !== 'null') {
                    return self::sample($option);
                }
            }
        }
        $type = $schema['type'] ?? null;
        if (\is_array($type)) {
            $type = array_values(array_filter($type, static fn(mixed $t): bool => $t !== 'null'))[0] ?? 'null';
        }

        return match ($type) {
            'string' => ($schema['format'] ?? null) === 'date-time' ? '2026-01-02T03:04:05.000Z' : 'text',
            'integer' => 7,
            'number' => 1.5,
            'boolean' => true,
            'array' => [self::sample(self::arr($schema['items'] ?? null))],
            'object' => isset($schema['properties'])
                ? array_map(static fn(mixed $p): mixed => self::sample(self::arr($p)), self::arr($schema['properties']))
                : (\is_array($schema['additionalProperties'] ?? null) && ($schema['additionalProperties']['type'] ?? null) === 'string'
                    ? ['X-Value' => 'a']
                    : ['snake_key' => 'a', 'camelKey' => 2]),
            default => null,
        };
    }

    public static function str(mixed $value): string
    {
        if (!\is_string($value) && !\is_int($value)) {
            throw new \UnexpectedValueException('Expected a string in the spec, got ' . get_debug_type($value));
        }

        return (string) $value;
    }

    public static function int(mixed $value): int
    {
        if (!\is_int($value) && !(\is_string($value) && is_numeric($value))) {
            throw new \UnexpectedValueException('Expected an integer in the spec, got ' . get_debug_type($value));
        }

        return (int) $value;
    }

    /**
     * @return list<mixed>
     */
    public static function list(mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            throw new \UnexpectedValueException('Expected a list in the spec, got ' . get_debug_type($value));
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    public static function arr(mixed $value): array
    {
        if (!\is_array($value)) {
            throw new \UnexpectedValueException('Expected an object in the spec, got ' . get_debug_type($value));
        }

        /** @var array<string, mixed> $value */
        return $value;
    }
}
