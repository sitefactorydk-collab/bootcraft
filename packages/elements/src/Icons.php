<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * The icons that pages can use. Pages store only the name, and the picture is drawn into the HTML, so visitors load
 * nothing for it. "npm run icons" makes the file.
 */
final class Icons
{
    /** All icons are drawn on a square with sides of this length. */
    public const SIZE = 16;

    /** @var array<string, array{title: string, words: string, paths: list<array{d: string, evenodd?: true}>}>|null */
    private static ?array $all = null;

    /**
     * @return array<string, array{title: string, words: string, paths: list<array{d: string, evenodd?: true}>}>
     */
    public static function all(): array
    {
        return self::$all ??= json_decode(
            (string) file_get_contents(dirname(__DIR__) . '/resources/icons.json'),
            true,
            8,
            JSON_THROW_ON_ERROR
        );
    }
}
