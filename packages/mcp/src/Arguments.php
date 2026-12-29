<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp;

use stdClass;

/**
 * Checks what an assistant sends against the schema of the tool. It knows only the parts of JSON Schema that our tools
 * use.
 */
final class Arguments
{
    /**
     * @param array<string, mixed> $schema
     *
     * @throws Refused
     */
    public static function check(array $schema, mixed $value, string $name = 'arguments'): void
    {
        $isRight = match ($schema['type'] ?? null) {
            'object'  => $value instanceof stdClass,
            'array'   => is_array($value),
            'string'  => is_string($value),
            'integer' => is_int($value),
            'boolean' => is_bool($value),
            default   => true,
        };

        if (!$isRight) {
            throw new Refused("$name must be of type {$schema['type']}.");
        }

        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            throw new Refused("$name must be one of: " . implode(', ', $schema['enum']) . '.');
        }

        if (is_int($value) && ($value < ($schema['minimum'] ?? $value) || $value > ($schema['maximum'] ?? $value))) {
            throw new Refused("$name is outside the allowed range.");
        }

        if (is_string($value) && preg_match_all('/./us', $value) > ($schema['maxLength'] ?? PHP_INT_MAX)) {
            throw new Refused("$name must not be longer than {$schema['maxLength']} characters.");
        }

        if (is_array($value) && isset($schema['items'])) {
            foreach ($value as $i => $item) {
                self::check($schema['items'], $item, "$name/$i");
            }
        }

        if ($value instanceof stdClass && isset($schema['properties'])) {
            self::checkObject($schema, $value, $name);
        }
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function checkObject(array $schema, stdClass $value, string $name): void
    {
        $properties = (array) $schema['properties'];
        $given      = get_object_vars($value);

        foreach ($schema['required'] ?? [] as $required) {
            if (!array_key_exists($required, $given)) {
                throw new Refused("$name needs \"$required\".");
            }
        }

        foreach ($given as $key => $item) {
            if (!isset($properties[$key])) {
                $known = implode(', ', array_keys($properties));

                throw new Refused("$name has no \"$key\". It can have: $known.");
            }

            self::check($properties[$key], $item, $name === 'arguments' ? (string) $key : "$name/$key");
        }
    }
}
