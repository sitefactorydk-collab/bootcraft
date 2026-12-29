<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Component;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Joomla derives the component name from "\Component\" in a namespace, which ours does not have.
 * See docs/decisions/0001-namespace-and-option.md.
 */
final class ExplicitOptionTest extends TestCase
{
    public function testControllersAndModelsSetTheirOption(): void
    {
        $root    = dirname(__DIR__, 2) . '/joomla/component';
        $checked = 0;
        $missing = [];

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if (!preg_match('#[/\\\\]src[/\\\\](Controller|Model)[/\\\\].+\.php$#', $file->getPathname())) {
                continue;
            }

            $checked++;

            if (!str_contains((string) file_get_contents($file->getPathname()), "\$option = 'com_sfpagebuilder';")) {
                $missing[] = $file->getPathname();
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $missing);
    }
}
