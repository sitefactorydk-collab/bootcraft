<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\HtmlImport;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;

/**
 * Texts from other editors as pages.
 */
final class HtmlImportTest extends TestCase
{
    public function testAnEmptyTextIsAnEmptyPage(): void
    {
        foreach (['', "\n", '<p>&nbsp;</p>', '<div><p></p></div>', '<hr id="system-readmore">'] as $html) {
            self::assertSame([], self::import($html), $html);
        }
    }

    public function testTextImagesTablesAndLines(): void
    {
        $elements = self::import(
            '<h1>Title</h1><p>Some <strong>bold</strong> text.</p><hr id="system-readmore"><p>Before '
            . '<a href="/a" target="_blank"><img src="images/a.jpg" alt="An image" width="300" height="200"></a>'
            . ' after</p><hr><table><caption>Prices</caption><thead><tr><th>A</th><th>B</th></tr></thead>'
            . '<tbody><tr><td>1</td></tr></tbody></table>'
        );

        self::assertSame(['text', 'image', 'text', 'divider', 'table'], array_column($elements, 'type'));
        self::assertSame(
            '<h2>Title</h2><p>Some <strong>bold</strong> text.</p><p>Before </p>',
            $elements[0]['props']['content']
        );
        self::assertSame(['src' => 'images/a.jpg', 'width' => 300, 'height' => 200], $elements[1]['props']['image']);
        self::assertSame('An image', $elements[1]['props']['alt']);
        self::assertSame(['url' => '/a', 'newTab' => true], $elements[1]['props']['link']);
        self::assertSame('<p> after</p>', $elements[2]['props']['content']);
        self::assertSame('Prices', $elements[4]['props']['caption']);
        self::assertTrue($elements[4]['props']['headerRow']);
        // Every row needs the same number of cells.
        self::assertSame(
            [[['text' => 'A'], ['text' => 'B']], [['text' => '1'], ['text' => '']]],
            array_column($elements[4]['props']['rows'], 'cells')
        );
    }

    /**
     * @dataProvider lost
     *
     * @param string[] $lost
     */
    public function testItSaysWhatCannotBeTakenOver(string $html, array $lost): void
    {
        self::assertSame($lost, HtmlImport::from($html)['lost']);
        self::import($html);
    }

    /**
     * @return array<string, array{string, string[]}>
     */
    public static function lost(): array
    {
        return [
            'nothing'          => ['<div class="a"><p style="color:red">A</p><ul><li>B</li></ul></div>', []],
            'frame and form'   => ['<p>A</p><iframe src="/x"></iframe><form><input></form>', ['iframe', 'form']],
            'image as data'    => ['<p><img src="data:image/png;base64,AA"></p>', ['img']],
            'bold in a table'  => ['<table><tr><td><b>A</b></td></tr></table>', ['table']],
            'connected cells'  => ['<table><tr><td colspan="2">A</td></tr></table>', ['table']],
            'too many columns' => ['<table><tr>' . str_repeat('<td>A</td>', 21) . '</tr></table>', ['table']],
        ];
    }

    public function testVeryLongTextsAreDivided(): void
    {
        $elements = self::import(str_repeat('<p>' . str_repeat('word ', 200) . '</p>', 250));

        self::assertSame(['text', 'text', 'text'], array_column($elements, 'type'));
        self::assertSame(250, substr_count(implode('', array_map(
            static fn (array $element): string => $element['props']['content'],
            $elements
        )), '<p>'));
    }

    /**
     * Every result must be a page that can be saved.
     *
     * @return list<array{type: string, props: array<string, mixed>}>
     */
    private static function import(string $html): array
    {
        $json = HtmlImport::from($html)['page'];
        $page = json_decode((new PageReader(Registry::builtIn()))->read($json)->toJson(), true);

        self::assertLessThan(2, count($page['root']));

        return $page['root'][0]['children'] ?? [];
    }
}
