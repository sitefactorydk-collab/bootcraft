<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * A colour such as #0b6b61, or a global colour of the website such as "global:brand". An empty one leaves the choice
 * to the template of the site.
 */
final class ColorType implements SettingType
{
    public const PATTERN = '^(?:#[0-9A-Fa-f]{6}|global:[a-z0-9-]{1,40})?$';

    /** What a reference to a global colour or font starts with. Its id follows. */
    public const REFERENCE = 'global:';

    /** @see Design::css() */
    public const VARIABLE = '--sfpb-color-';

    /**
     * The colour as CSS understands it. If a global colour does not exist any more, CSS ignores it.
     */
    public static function css(string $value): string
    {
        return str_starts_with($value, self::REFERENCE)
            ? 'var(' . self::VARIABLE . substr($value, strlen(self::REFERENCE)) . ')'
            : $value;
    }

    public function controls(): array
    {
        return ['color'];
    }

    public function problems(mixed $value): array
    {
        return is_string($value) && preg_match('/' . self::PATTERN . '/D', $value)
            ? []
            : ['must be a colour with six digits, such as #0b6b61, a global colour, such as global:brand, or empty'];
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
            'description' => 'A colour such as #0b6b61, or a global colour of the website, such as global:brand.'
                . ' Empty for the colour of the site.',
        ];
    }
}
