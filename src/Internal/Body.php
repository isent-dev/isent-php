<?php

declare(strict_types=1);

namespace Isent\Internal;

/**
 * Prepares a request body for JSON. Dates become ISO 8601 strings in UTC. Every value the API types as an object is
 * sent as a JSON object, even when it is empty or its keys are `0, 1, ...` (which PHP would send as an array): the
 * body itself, the free-form maps (contact `properties`, email `headers`, template `variables`, segment `filter`,
 * event `payload`) and nested objects such as `template` or each tag. Lists stay lists, keys are never changed and
 * null values are kept. A `stdClass` or `ArrayObject` anywhere is sent as an object.
 *
 * @internal
 */
final class Body
{
    /**
     * @param list<string> $objects Dot-separated paths of the values that are objects; `*` matches any list item.
     * @param bool $object Whether the body itself is an object (false for the bodies that are lists).
     */
    public static function prepare(mixed $body, array $objects = [], bool $object = true): mixed
    {
        return self::walk($body, array_map(static fn(string $path): array => explode('.', $path), $objects), $object);
    }

    /**
     * @param list<list<string>> $paths
     */
    private static function walk(mixed $value, array $paths, bool $object): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.v\Z');
        }
        if ($value instanceof \stdClass || $value instanceof \ArrayObject) {
            $value = $value instanceof \ArrayObject ? $value->getArrayCopy() : get_object_vars($value);
            $object = true;
        }
        if (!\is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $key => $item) {
            $rest = [];
            $isObject = false;
            foreach ($paths as $path) {
                if ($path[0] === '*' ? !\is_int($key) : $path[0] !== (string) $key) {
                    continue;
                }
                if (\count($path) === 1) {
                    $isObject = true;
                } else {
                    $rest[] = \array_slice($path, 1);
                }
            }
            $out[$key] = self::walk($item, $rest, $isObject);
        }

        return $object ? (object) $out : $out;
    }
}
