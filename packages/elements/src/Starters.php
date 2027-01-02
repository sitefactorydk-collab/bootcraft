<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements;

/**
 * What a new header or footer begins with: the name of the website and its main menu.
 */
final class Starters
{
    private const FOLDER = __DIR__ . '/../starters';

    public const ALL = ['header', 'footer'];

    /**
     * @param string $name One of ALL.
     * @param string $site The name of the website.
     * @param string $menu The name of its main menu, or empty.
     *
     * @return string A page as JSON. The CMS checks it like any other.
     */
    public static function page(string $name, string $site, string $menu): string
    {
        $page = json_decode(
            (string) file_get_contents(self::FOLDER . '/' . basename($name) . '.json'),
            true,
            64,
            JSON_THROW_ON_ERROR
        );

        array_walk_recursive($page, static function (mixed &$value, int|string $key) use ($site, $menu): void {
            if (is_string($value)) {
                $name  = mb_substr($site, 0, 200);
                // Formatted text is HTML.
                $name  = $key === 'content' ? htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $name;
                $value = strtr($value, ['{site}' => $name, '{menu}' => $menu]);
            }
        });

        return json_encode($page, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
