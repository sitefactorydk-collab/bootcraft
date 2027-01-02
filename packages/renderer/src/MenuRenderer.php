<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

use Sitefactory\Bootcraft\Elements\SafeUrl;

/**
 * The list of a menu. An entry with others below it has a button that opens them, so that it works by keyboard and
 * touch. menu.ts in the elements makes the buttons work, and the one in the editor makes the same HTML.
 *
 * The name of the button is the title of the entry. Screen readers add that it opens something, in the language of the
 * user.
 */
final class MenuRenderer
{
    /**
     * @param list<MenuEntry> $entries
     * @param string          $id       Begins the ids of the lists below. It must be unique on the page.
     * @param bool            $withSubmenus Whether the entries below others are shown.
     */
    public static function render(array $entries, string $id, bool $withSubmenus): string
    {
        return self::list($entries, $id, $withSubmenus, '');
    }

    /**
     * @param list<MenuEntry> $entries
     */
    private static function list(array $entries, string $id, bool $withSubmenus, string $attributes): string
    {
        $html = '';

        foreach ($entries as $i => $entry) {
            $html .= self::entry($entry, "$id-$i", $withSubmenus);
        }

        return "<ul class=\"bootcraft-menu-list\"$attributes>$html</ul>";
    }

    private static function entry(MenuEntry $entry, string $id, bool $withSubmenus): string
    {
        $title = self::escape($entry->title);
        $url   = SafeUrl::isSafe($entry->url) ? $entry->url : '';
        $below = $withSubmenus && $entry->entries !== [];
        $html  = '<li class="bootcraft-menu-entry' . ($entry->isActive() ? ' bootcraft-menu-active' : '') . '">';

        if ($url !== '') {
            $html .= '<a class="bootcraft-menu-link" href="' . self::escape($url) . '"'
                . ($entry->newTab ? ' target="_blank" rel="noopener"' : '')
                . ($entry->isCurrent ? ' aria-current="page"' : '') . ">$title</a>";
        } elseif (!$below) {
            $html .= "<span class=\"bootcraft-menu-link\">$title</span>";
        }

        if ($below) {
            $arrow = '<span class="bootcraft-menu-arrow" aria-hidden="true"></span>';
            $html .= '<button class="bootcraft-menu-toggle' . ($url === '' ? ' bootcraft-menu-link' : '')
                . '" type="button" aria-expanded="false" aria-controls="' . self::escape($id) . '"'
                . ($url === '' ? ">$title$arrow" : " aria-label=\"$title\">$arrow") . '</button>'
                . self::list($entry->entries, $id, true, ' id="' . self::escape($id) . '"');
        }

        return "$html</li>";
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
