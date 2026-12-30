<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\Icons;

final class IconsTest extends TestCase
{
    public function testTheFileHoldsOnlyShapes(): void
    {
        self::assertGreaterThan(200, count(Icons::all()));

        foreach (Icons::all() as $name => $icon) {
            self::assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $name);
            self::assertNotSame('', $icon['title'], $name);
            self::assertNotSame([], $icon['paths'], $name);

            foreach ($icon['paths'] as $path) {
                self::assertSame([], array_diff(array_keys($path), ['d', 'evenodd']), $name);
                self::assertMatchesRegularExpression('/^[MmLlHhVvCcSsQqTtAaZz0-9 .,-]+$/D', $path['d'], $name);
            }
        }
    }

    /**
     * Pages store the names, so the list may grow, but nothing may disappear from it.
     */
    public function testTheListAndTheFileBelongTogether(): void
    {
        $list = file(dirname(__DIR__, 2) . '/build/icons.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $list = array_filter($list, static fn (string $line): bool => !str_starts_with($line, '#'));

        self::assertSame(
            array_map(static fn (string $line): string => trim(explode('|', $line)[0]), array_values($list)),
            array_keys(Icons::all())
        );
    }
}
