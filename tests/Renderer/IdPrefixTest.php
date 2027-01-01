<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Renderer;

use DOMDocument;
use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Renderer\PageIds;
use Sitefactory\Bootcraft\Renderer\PageRenderer;

/**
 * The same layout can be on a page of the website more than once, for example in two copies of a module.
 */
final class IdPrefixTest extends TestCase
{
    /**
     * @dataProvider samples
     */
    public function testTwoCopiesShareNoIdsAndNoStyles(string $file): void
    {
        $registry = Registry::builtIn();
        $renderer = new PageRenderer($registry);
        $page     = (new PageReader($registry))->read((string) file_get_contents($file), mayUseHtml: true);
        $html     = [];
        $names    = [];

        foreach (['module1-', 'module2-'] as $prefix) {
            $copy   = $page->withIdPrefix($prefix);
            $html[] = $renderer->render($copy);
            $css    = $renderer->css($copy);
            preg_match_all('/\.(bootcraft-(?:style|outer)-[\w-]+)/', $css, $classes);
            $names[] = [...self::idsIn(end($html)), ...array_unique($classes[1])];

            foreach ($classes[1] as $class) {
                self::assertStringContainsString($class, end($html));
            }
        }

        self::assertSame([], array_intersect(...$names));
        self::assertSame($html[1], str_replace('module1-', 'module2-', $html[0]));
        // Nothing else is different, and what is stored stays as it is.
        self::assertSame($renderer->render($page), str_replace('module1-', '', $html[0]));
        self::assertSame($page->toJson(), str_replace('module1-', '', $page->withIdPrefix('module1-')->toJson()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function samples(): iterable
    {
        foreach (glob(dirname(__DIR__) . '/fixtures/pages/*.json') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    public function testAddOnsGetThePrefixToo(): void
    {
        $ids = new PageIds('module1-');

        self::assertSame('module1-question', $ids->claim('question'));
        self::assertSame('module1-question-2', $ids->claim('question'));
        self::assertSame('question', (new PageIds())->claim('question'));
    }

    /**
     * @return string[]
     */
    private static function idsIn(string $html): array
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html, LIBXML_NOERROR);
        $ids = [];

        foreach ($document->getElementsByTagName('*') as $element) {
            if ($element->getAttribute('id') !== '') {
                $ids[] = $element->getAttribute('id');
            }
        }

        return $ids;
    }
}
