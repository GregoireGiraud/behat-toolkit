<?php

declare(strict_types=1);

namespace GGiraud\BehatMcp;

use Imbo\BehatApiExtension\ArrayContainsComparator;

/** @internal */
final class JsonAssertions
{
    public static function objectKeys(mixed $object, mixed $keys): void
    {
        if (!$object instanceof \stdClass || !\is_array($keys)) {
            throw new \RuntimeException('Expected a JSON object and a list of its keys.');
        }

        $actual = array_keys(get_object_vars($object));
        sort($actual);
        sort($keys);
        self::same($keys, $actual);
    }

    public static function at(mixed $value, string $pointer): mixed
    {
        if ('' === $pointer) {
            return $value;
        }

        if (!str_starts_with($pointer, '/')) {
            throw new \InvalidArgumentException('Expected a JSON Pointer starting with /.');
        }

        foreach (explode('/', substr($pointer, 1)) as $token) {
            $key = str_replace(['~1', '~0'], ['/', '~'], $token);
            $fields = $value instanceof \stdClass ? get_object_vars($value) : $value;
            if (!\is_array($fields) || !\array_key_exists($key, $fields)) {
                throw new \OutOfBoundsException('Missing JSON Pointer: '.$pointer);
            }

            $value = $fields[$key];
        }

        return $value;
    }

    public static function absent(mixed $value, string $pointer): void
    {
        try {
            self::at($value, $pointer);
        } catch (\OutOfBoundsException) {
            return;
        }

        throw new \RuntimeException('Unexpected JSON Pointer: '.$pointer);
    }

    public static function contains(mixed $actual, mixed $expected, ArrayContainsComparator $comparator): void
    {
        $needle = json_decode(json_encode($expected, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
        $haystack = json_decode(json_encode($actual, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($needle) || !\is_array($haystack) || !$comparator->compare($needle, $haystack)) {
            throw new \RuntimeException(sprintf('Expected JSON to contain %s, got %s.', json_encode($expected), json_encode($actual)));
        }
    }

    public static function equal(mixed $actual, mixed $expected): void
    {
        if (json_encode(self::canonicalJson($expected), \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION) !== json_encode(self::canonicalJson($actual), \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION)) {
            throw new \RuntimeException(sprintf('Expected JSON %s, got %s.', json_encode($expected), json_encode($actual)));
        }
    }

    private static function canonicalJson(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $fields = get_object_vars($value);
            ksort($fields);

            return (object) array_map(self::canonicalJson(...), $fields);
        }

        return \is_array($value) ? array_map(self::canonicalJson(...), $value) : $value;
    }

    public static function same(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(\sprintf('Expected %s, got %s.', json_encode($expected), json_encode($actual)));
        }
    }
}
