<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Component;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Administrator\Part\PartRules;

/**
 * Which header and which footer a page gets.
 */
final class PartRulesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        defined('_JEXEC') || define('_JEXEC', 1);
        require_once dirname(__DIR__, 2) . '/joomla/component/administrator/src/Part/PartRules.php';
    }

    /**
     * @dataProvider pages
     *
     * @param list<array<int|string, mixed>> $parts
     * @param array<string, int>             $expected Kind => id.
     */
    public function testTheMostPreciseRuleWins(array $parts, int $menuItem, ?string $language, array $expected): void
    {
        $parts  = array_map(self::part(...), $parts);
        $chosen = PartRules::choose($parts, $menuItem, $language);

        self::assertSame($expected, array_map(static fn (object $part): int => $part->id, $chosen));
        // The order in the database means nothing.
        self::assertEquals($chosen, PartRules::choose(array_reverse($parts), $menuItem, $language));
    }

    /**
     * @return array<string, array{list<array<int|string, mixed>>, int, ?string, array<string, int>}>
     */
    public static function pages(): array
    {
        $all      = ['id' => 1];
        $selected = ['id' => 2, 'assignment' => 'selected', 'menu_items' => '[5,6]'];
        $except   = ['id' => 3, 'assignment' => 'except', 'menu_items' => '[5]'];
        $danish   = ['id' => 4, 'language' => 'da-DK'];

        return [
            'nothing'                            => [[], 5, null, []],
            'everywhere'                         => [[$all], 5, null, ['header' => 1]],
            'everywhere, also on an error page'  => [[$all], 0, null, ['header' => 1]],
            'a chosen menu item'                 => [[$all, $selected], 6, null, ['header' => 2]],
            'another menu item'                  => [[$all, $selected], 7, null, ['header' => 1]],
            'only for others'                    => [[$selected], 7, null, []],
            'chosen ones not on an error page'   => [[$selected], 0, null, []],
            'not on a menu item'                 => [[$except], 5, null, []],
            'on all but one'                     => [[$except], 6, null, ['header' => 3]],
            'all but one, on an error page'      => [[$except], 0, null, ['header' => 3]],
            'two that are equal'                 => [[$except, $all], 6, null, ['header' => 1]],
            'a language'                         => [[$all, $danish], 7, 'da-DK', ['header' => 4]],
            'another language'                   => [[$all, $danish], 7, 'en-GB', ['header' => 1]],
            'a menu item before a language'      => [[$all, $danish, $selected], 5, 'da-DK', ['header' => 2]],
            'both are better than one'           => [
                [$selected, ['id' => 9, 'language' => 'da-DK'] + $selected], 5, 'da-DK', ['header' => 9],
            ],
            'a website without languages'        => [[$danish], 7, null, ['header' => 4]],
            'one of each'                        => [
                [$all, $selected, ['id' => 8, 'kind' => 'footer']], 5, null, ['header' => 2, 'footer' => 8],
            ],
            'damaged menu items'                 => [
                [['menu_items' => '{"broken'] + $selected, ['id' => 7, 'menu_items' => 'x'] + $except], 5, null,
                ['header' => 7],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $different
     */
    private static function part(array $different): object
    {
        return (object) ($different + [
            'kind' => 'header', 'language' => '*', 'assignment' => 'all', 'menu_items' => '[]',
        ]);
    }
}
