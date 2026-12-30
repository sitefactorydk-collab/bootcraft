<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * A global font of the website, such as "global:headings". An empty one leaves the choice to the template of the site.
 */
final class FontType implements SettingType
{
    private const PATTERN = '^(?:global:[a-z0-9-]{1,40})?$';

    /** @see \Sitefactory\SFPageBuilder\Elements\Design::css() */
    public const VARIABLE = '--sfpb-font-';

    public static function css(string $value): string
    {
        return $value === '' ? '' : 'var(' . self::VARIABLE . substr($value, strlen(ColorType::REFERENCE)) . ')';
    }

    public function controls(): array
    {
        return ['font'];
    }

    public function problems(mixed $value): array
    {
        return is_string($value) && preg_match('/' . self::PATTERN . '/D', $value)
            ? []
            : ['must be a global font, such as global:headings, or empty'];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return [
            'type'        => 'string',
            'pattern'     => self::PATTERN,
            'description' => 'Its id with "global:" in front, such as global:headings.',
        ];
    }
}
