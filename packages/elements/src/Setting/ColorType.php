<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * A colour such as #0b6b61. An empty one leaves the choice to the template of the site.
 */
final class ColorType implements SettingType
{
    public const PATTERN = '^(?:#[0-9A-Fa-f]{6})?$';

    public function controls(): array
    {
        return ['color'];
    }

    public function problems(mixed $value): array
    {
        return is_string($value) && preg_match('/' . self::PATTERN . '/D', $value)
            ? []
            : ['must be a colour with six digits, such as #0b6b61, or empty'];
    }

    public function normalise(mixed $value): mixed
    {
        return strtolower($value);
    }

    public function jsonSchema(): array
    {
        return [
            'type'        => 'string',
            'pattern'     => self::PATTERN,
            'description' => 'A colour such as #0b6b61. Empty for the colour of the site.',
        ];
    }
}
