<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Transfer;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Transfer\References;

final class ReferencesTest extends TestCase
{
    public function testNothingChangesIfNothingIsReplaced(): void
    {
        $registry = Registry::builtIn();

        foreach (glob(dirname(__DIR__) . '/fixtures/pages/*.json') ?: [] as $file) {
            $page = (new PageReader($registry))->readStored((string) file_get_contents($file));
            $same = References::replace($page, $registry, static fn (string $kind, string $value): string => $value);

            self::assertSame($page->toJson(), $same, basename($file));
        }
    }

    public function testItFindsAndReplacesEveryKind(): void
    {
        $registry = Registry::builtIn();
        $page     = $this->page([
            self::element('image', ['image' => ['src' => 'images/a.jpg'], 'link' => ['url' => 'page?id=1']]),
            self::element('gallery', ['images' => [['image' => ['src' => 'images/b.jpg']]]]),
            self::element('text', ['content' => '<p><a href="page?id=2&amp;x=1">A &amp; B</a></p>']),
            self::element('html', ['code' => "<img src='images/c.jpg'>"
                . '<i data-x=1 style="background:url(images/d.jpg)"></i>'
                . '<a class="x" href = "page?id=3">images/e.jpg</a>']),
            self::element('heading', ['text' => 'Hello'], [
                'textColor' => ['base' => 'global:brand', 'md' => '#123456'], 'fontFamily' => ['base' => 'global:head'],
                'backgroundImage' => ['md' => 'images/f.jpg'],
            ]),
        ]);

        $expected = [
            'media' => ['images/a.jpg', 'images/b.jpg', 'images/c.jpg', 'images/d.jpg', 'images/f.jpg'],
            'link'  => ['page?id=1', 'page?id=2&x=1', 'page?id=3'],
            'color' => ['brand'],
            'font'  => ['head'],
        ];
        self::assertEqualsCanonicalizing($expected, References::find($page, $registry));

        $json = References::replace($page, $registry, static fn (string $kind, string $value): string => match ($kind) {
            'media' => "new/$value", 'link' => "$value&y=2", 'color' => '', 'font' => 'other',
        });
        // The result is a correct page.
        $new = (new PageReader($registry))->read($json, null, null, true);

        self::assertEqualsCanonicalizing([
            'media' => array_map(static fn (string $address): string => "new/$address", $expected['media']),
            'link'  => ['page?id=1&y=2', 'page?id=2&x=1&y=2', 'page?id=3&y=2'],
            'color' => [],
            'font'  => ['other'],
        ], References::find($new, $registry));
        self::assertStringContainsString('<a href=\"page?id=2&amp;x=1&amp;y=2\">A &amp; B</a>', $json);
        self::assertStringContainsString('"textColor":{"md":"#123456"}', $new->toJson());
        // Only addresses change, not what people read.
        self::assertStringContainsString('>images/e.jpg</a>', $json);
    }

    public function testAnAddressCannotAddMarkupToRawHtml(): void
    {
        $registry = Registry::builtIn();
        $page     = $this->page([self::element('html', ['code' => '<img src="a.jpg">'])]);
        $json     = References::replace($page, $registry, static fn (): string => 'x" onerror="alert(1)');

        self::assertStringNotContainsString('onerror=\"', $json);
    }

    /**
     * @param list<array<string, mixed>> $elements
     */
    private function page(array $elements): Page
    {
        foreach ($elements as $i => $element) {
            $elements[$i]['id'] = "e$i";
        }

        return (new PageReader(Registry::builtIn()))->read(json_encode(['schemaVersion' => 2, 'root' => [
            ['id' => 's', 'children' => $elements] + self::element('section', []),
        ]], JSON_THROW_ON_ERROR), null, null, true);
    }

    /**
     * @param array<string, mixed> $props
     * @param array<string, mixed> $styles
     *
     * @return array<string, mixed>
     */
    private static function element(string $type, array $props, array $styles = []): array
    {
        return [
            'type' => $type, 'version' => Registry::builtIn()->get($type)->version, 'props' => (object) $props,
            'styles' => (object) $styles, 'children' => [],
        ];
    }
}
