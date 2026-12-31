<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Elements\Templates;
use Sitefactory\SFPageBuilder\Renderer\PageRenderer;

/**
 * The page templates must follow the same rules as any other page, and be good examples.
 */
final class TemplatesTest extends TestCase
{
    /**
     * @dataProvider templates
     *
     * @param array{title: string, description: string, page: string} $template
     */
    public function testEveryTemplateCanBeSavedByAnybody(array $template): void
    {
        self::assertNotSame('', $template['title']);
        self::assertNotSame('', $template['description']);

        // Without the permission for raw HTML.
        $page = (new PageReader(Registry::builtIn()))->read($template['page']);

        self::assertGreaterThan(2, count($page->root));
        self::assertSame([], $page->unavailable());
    }

    /**
     * @dataProvider templates
     *
     * @param array{title: string, description: string, page: string} $template
     */
    public function testHeadingsAreInOrderAndNothingComesFromElsewhere(array $template): void
    {
        $registry = Registry::builtIn();
        $html     = (new PageRenderer($registry))->render((new PageReader($registry))->read($template['page']));

        preg_match_all('/<h([1-6])\b/', $html, $found);
        $levels = array_map('intval', $found[1]);

        self::assertSame(1, $levels[0] ?? null);
        self::assertCount(1, array_keys($levels, 1, true));

        foreach (array_slice($levels, 1) as $i => $level) {
            self::assertLessThanOrEqual($levels[$i] + 1, $level, 'No level may be left out');
        }

        self::assertDoesNotMatchRegularExpression('~https?://~', $template['page']);
        self::assertDoesNotMatchRegularExpression('/href=""/', $html);
    }

    /**
     * @return iterable<string, array{array{title: string, description: string, page: string}}>
     */
    public static function templates(): iterable
    {
        foreach (Templates::all() as $name => $template) {
            yield $name => [$template];
        }
    }
}
