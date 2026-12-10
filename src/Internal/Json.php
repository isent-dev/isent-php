<?php

declare(strict_types=1);

namespace Isent\Internal;

/**
 * JSON for the wire, without PHP's usual losses.
 *
 *  - Encoding uses the shortest float that reads back the same (`serialize_precision` -1), whatever php.ini says,
 *    keeps `1.0` a float, leaves slashes and Unicode unescaped, and names the field of a string that is not UTF-8.
 *  - Decoding keeps big integers as digit strings instead of rounding them to floats, and keeps the JSON objects
 *    that a PHP array would turn into a JSON array (`{}`, `{"0": ...}`) as `stdClass`, so encoding the result again
 *    gives the same JSON. Every other object becomes an array.
 *
 * @internal
 */
final class Json
{
    private const ENCODE = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @throws \InvalidArgumentException when the value cannot be JSON (a string that is not UTF-8, INF or NAN, ...).
     */
    public static function encode(mixed $value): string
    {
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        try {
            return json_encode($value, self::ENCODE);
        } catch (\JsonException $error) {
            $where = self::badString($value);
            throw new \InvalidArgumentException(
                $where === null
                    ? 'The request cannot be sent as JSON: ' . $error->getMessage() . '.'
                    : \sprintf('The request cannot be sent as JSON: %s is not valid UTF-8. Send text as UTF-8, and binary content as a base64 attachment.', $where),
                0,
                $error,
            );
        } finally {
            ini_set('serialize_precision', $precision === false ? '-1' : $precision);
        }
    }

    /**
     * @throws \JsonException
     */
    public static function decode(string $text): mixed
    {
        return self::tree(json_decode($text, false, 512, \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING));
    }

    /**
     * A decoded value as plain PHP arrays: every `stdClass` becomes an array (`{}` is then `[]`).
     */
    public static function toPhp(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }

        return \is_array($value) ? array_map(self::toPhp(...), $value) : $value;
    }

    /**
     * An object's fields, one level down (nested values stay as decoded); null for anything but an object.
     *
     * @return array<array-key, mixed>|null
     */
    public static function fields(mixed $value): ?array
    {
        if ($value instanceof \stdClass) {
            return get_object_vars($value);
        }
        if (\is_array($value) && ($value === [] || !array_is_list($value))) {
            return $value;
        }

        return null;
    }

    private static function tree(mixed $value): mixed
    {
        if (\is_array($value)) {
            return array_map(self::tree(...), $value);
        }
        if (!$value instanceof \stdClass) {
            return $value;
        }
        $fields = array_map(self::tree(...), get_object_vars($value));

        return $fields === [] || array_is_list($fields) ? (object) $fields : $fields;
    }

    /**
     * The path of the first string (or key) that is not UTF-8, such as `subject` or `headers.X-Note`.
     */
    private static function badString(mixed $value, string $path = ''): ?string
    {
        if (\is_string($value)) {
            return preg_match('//u', $value) === 1 ? null : ($path === '' ? 'the body' : '`' . $path . '`');
        }
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }
        if (!\is_array($value)) {
            return null;
        }
        foreach ($value as $key => $item) {
            $here = $path === '' ? (string) $key : $path . '.' . $key;
            if (\is_string($key) && preg_match('//u', $key) !== 1) {
                return 'a key in ' . ($path === '' ? 'the body' : '`' . $path . '`');
            }
            $found = self::badString($item, $here);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
