<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Elements\Starters;
use Sitefactory\Bootcraft\Renderer\PageRenderer;

/**
 * What a new header or footer begins with.
 */
final class StartersTest extends TestCase
{
    /**
     * @dataProvider names
     */
    public function testTheyAreValidPages(string $name, string $site, string $menu, string $text): void
    {
        $registry = Registry::builtIn();
        $json     = Starters::page($name, $site, $menu);
        $page     = (new PageReader($registry))->read($json);

        self::assertSame([], $page->unavailable());
        self::assertStringContainsString($text, (new PageRenderer($registry))->render($page));
        self::assertStringContainsString(sprintf('"menu":"%s"', $menu), $json);
        self::assertStringNotContainsString('{', $text);
        self::assertStringNotContainsString('{site}', $json);
        self::assertStringNotContainsString('{menu}', $json);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function names(): array
    {
        $cases = [];

        foreach (Starters::ALL as $name) {
            $cases["$name"]                = [$name, 'Café Lindholm', 'mainmenu', 'Café Lindholm'];
            $cases["$name with a special name"] = [$name, 'A & <b>"B"</b>', '', 'A &amp; &lt;b&gt;'];
            $cases["$name with a long name"]    = [$name, str_repeat('ø', 300), 'main', str_repeat('ø', 200)];
        }

        return $cases;
    }
}
