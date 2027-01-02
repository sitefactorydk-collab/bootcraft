<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Part;

defined('_JEXEC') or die;

/**
 * Decides which header and which footer a page gets. It is never more than one of each.
 *
 * The one with the most precise rule wins: chosen menu items come before everything else, then a language. If two are
 * equal, it is the one that was made first.
 */
final class PartRules
{
    public const EVERYWHERE = 'all';

    /** Only on the chosen menu items. */
    public const SELECTED = 'selected';

    /** Everywhere, but not on the chosen menu items. */
    public const EXCEPT = 'except';

    public const ALL = [self::EVERYWHERE, self::SELECTED, self::EXCEPT];

    /**
     * @param   object[]     $parts     Published ones, with "id", "kind", "language", "assignment" and "menu_items".
     * @param   int          $menuItem  The menu item of the page. 0 if there is none, for example on an error page.
     * @param   string|null  $language  The language of the page. Null if the website does not separate languages.
     *
     * @return  array<string, object>  Kind => the part that is shown.
     */
    public static function choose(array $parts, int $menuItem, ?string $language): array
    {
        usort($parts, static fn (object $a, object $b): int => (int) $a->id <=> (int) $b->id);

        $chosen = [];
        $best   = [];

        foreach ($parts as $part) {
            $weight = self::weight($part, $menuItem, $language);

            if ($weight !== null && $weight > ($best[$part->kind] ?? -1)) {
                $best[$part->kind]   = $weight;
                $chosen[$part->kind] = $part;
            }
        }

        return $chosen;
    }

    /**
     * The menu items in the column of the database.
     *
     * @return  list<int>
     */
    public static function menuItems(string $stored): array
    {
        $ids = json_decode($stored, true);

        return array_values(array_filter(is_array($ids) ? $ids : [], is_int(...)));
    }

    /**
     * How precise the rule is, or null if the part does not belong on the page.
     */
    private static function weight(object $part, int $menuItem, ?string $language): ?int
    {
        $isListed   = in_array($menuItem, self::menuItems((string) $part->menu_items), true);
        $isSelected = $part->assignment === self::SELECTED;
        $isForAll   = $language === null || $part->language === '*';

        return match (true) {
            !$isForAll && $part->language !== $language       => null,
            $isSelected && !$isListed                         => null,
            $part->assignment === self::EXCEPT && $isListed   => null,
            default                                           => ($isSelected ? 2 : 0) + ($isForAll ? 0 : 1),
        };
    }
}
