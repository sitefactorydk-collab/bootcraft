<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * A video on YouTube or Vimeo, such as "youtube:M7lc1UVf-VE". Only the provider and its id are stored, never an address
 * or HTML, so nothing else can be loaded.
 */
final class EmbedType implements SettingType
{
    /** Videos on Vimeo that are not listed have a second part. */
    public const PATTERN = '^(?:youtube:[A-Za-z0-9_-]{11}|vimeo:[0-9]{6,12}(?::[0-9a-f]{6,16})?)?$';

    public const PROVIDERS = ['youtube' => 'YouTube', 'vimeo' => 'Vimeo'];

    /**
     * The name of the provider, or an empty text.
     */
    public static function provider(string $value): string
    {
        return self::isValid($value) ? self::PROVIDERS[explode(':', $value)[0]] ?? '' : '';
    }

    /**
     * The page of the video on the website of the provider.
     */
    public static function page(string $value): string
    {
        [$provider, $id, $hash] = self::isValid($value) ? explode(':', "$value::") : ['', '', ''];

        return match ($provider) {
            'youtube' => "https://www.youtube.com/watch?v=$id",
            'vimeo'   => "https://vimeo.com/$id" . ($hash === '' ? '' : "/$hash"),
            default   => '',
        };
    }

    private static function isValid(mixed $value): bool
    {
        return is_string($value) && preg_match('/' . self::PATTERN . '/D', $value) === 1;
    }

    public function controls(): array
    {
        return ['embed'];
    }

    public function problems(mixed $value): array
    {
        return self::isValid($value)
            ? []
            : ['must be a video such as youtube:M7lc1UVf-VE or vimeo:76979871, or empty'];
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
            'description' => '"youtube:" or "vimeo:" and the id of the video. For'
                . ' https://www.youtube.com/watch?v=M7lc1UVf-VE, this is youtube:M7lc1UVf-VE. For'
                . ' https://vimeo.com/76979871/abcdef1234, it is vimeo:76979871:abcdef1234. Empty for none.',
        ];
    }
}
