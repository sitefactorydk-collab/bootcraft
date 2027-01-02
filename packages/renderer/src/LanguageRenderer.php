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
 * The list of languages. It has the same tags and classes as a menu, so menu.css and menu.ts also work for it. The one
 * in the editor makes the same HTML.
 *
 * Every language is written in itself, and says so. Otherwise, screen readers would read "Dansk" as an English word.
 */
final class LanguageRenderer
{
    /**
     * @param list<LanguageLink> $languages
     * @param string             $id       For the list below the button. It must be unique on the page.
     * @param bool               $isShort  Whether only the short forms can be seen. Screen readers say both.
     * @param bool               $asButton Whether a button with the current language opens the list.
     * @param string             $name     For the button, if the current language is none of these. Not escaped.
     */
    public static function render(
        array $languages,
        string $id,
        bool $isShort,
        bool $asButton,
        string $name
    ): string {
        $items   = '';
        $current = self::escape($name);
        $lang    = '';

        foreach ($languages as $language) {
            $text   = self::text($language, $isShort);
            $about  = ' lang="' . self::escape($language->tag) . '"' . ($language->isRtl ? ' dir="rtl"' : '');
            $url    = SafeUrl::isSafe($language->url) ? $language->url : '';
            $items .= '<li class="bootcraft-menu-entry' . ($language->isCurrent ? ' bootcraft-menu-active' : '') . '">'
                . '<a class="bootcraft-menu-link"' . ($url === '' ? '' : ' href="' . self::escape($url) . '"')
                . $about . ' hreflang="' . self::escape($language->tag) . '"'
                . ($language->isCurrent ? ' aria-current="true"' : '') . ">$text</a></li>";

            if ($language->isCurrent) {
                [$current, $lang] = [$text, $about];
            }
        }

        if (!$asButton) {
            return "<ul class=\"bootcraft-menu-list\">$items</ul>";
        }

        $id = self::escape($id);

        return '<ul class="bootcraft-menu-list"><li class="bootcraft-menu-entry">'
            . '<button class="bootcraft-menu-toggle bootcraft-menu-link" type="button" aria-expanded="false"'
            . " aria-controls=\"$id\"><span$lang>$current</span>"
            . '<span class="bootcraft-menu-arrow" aria-hidden="true"></span></button>'
            . "<ul class=\"bootcraft-menu-list\" id=\"$id\">$items</ul></li></ul>";
    }

    /**
     * What can be seen must be part of the name, or people who speak to their computer could not use it.
     */
    private static function text(LanguageLink $language, bool $isShort): string
    {
        $title = self::escape($language->title);

        return $isShort
            ? self::escape($language->code) . "<span class=\"visually-hidden\"> $title</span>"
            : $title;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
