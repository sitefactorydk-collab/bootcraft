<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * Checks the keys of the arrays that element definitions consist of.
 */
final class Shape
{
    /**
     * Decoded JSON does not tell {} from [], so an empty array counts as both an object and a list.
     */
    public static function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    public static function isList(mixed $value): bool
    {
        return is_array($value) && array_is_list($value);
    }

    /**
     * @param string[] $required
     * @param string[] $optional
     *
     * @return array<string, mixed>
     */
    public static function object(mixed $value, string $where, array $required, array $optional = []): array
    {
        if (!self::isObject($value)) {
            throw new InvalidDefinition("$where must be an object");
        }

        $keys    = array_map('strval', array_keys($value));
        $missing = array_diff($required, $keys);
        $unknown = array_diff($keys, $required, $optional);

        if ($missing !== []) {
            throw new InvalidDefinition("$where needs: " . implode(', ', $missing));
        }

        if ($unknown !== []) {
            throw new InvalidDefinition("$where has unknown keys: " . implode(', ', $unknown));
        }

        return $value;
    }

    /**
     * @return list<mixed>
     */
    public static function list(mixed $value, string $where): array
    {
        if (!self::isList($value)) {
            throw new InvalidDefinition("$where must be a list");
        }

        return $value;
    }

    public static function text(mixed $value, string $where): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidDefinition("$where must be a text that is not empty");
        }

        return $value;
    }

    public static function matching(mixed $value, string $pattern, string $where): string
    {
        if (!is_string($value) || !preg_match($pattern, $value)) {
            throw new InvalidDefinition("$where is not valid");
        }

        return $value;
    }
}
