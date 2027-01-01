<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Renderer;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Elements\Templates;
use Sitefactory\Bootcraft\Renderer\PageRenderer;
use Sitefactory\Bootcraft\Renderer\ReadableCopy;

/**
 * The simple HTML that a CMS keeps as the normal text of an article.
 */
final class ReadableCopyTest extends TestCase
{
    private const ALLOWED = [
        'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'blockquote', 'pre', 'hr', 'table',
        'caption', 'tr', 'th', 'td', 'a', 'img', 'br', 'strong', 'em', 'u', 's', 'small', 'sub', 'sup', 'code', 'cite',
        'abbr', 'mark', 'q', 'del', 'ins', 'kbd',
    ];

    private const ATTRIBUTES = ['href', 'src', 'alt', 'width', 'height', 'start', 'colspan', 'rowspan', 'scope'];

    public function testTheIntroEndsWithTheFirstParagraph(): void
    {
        $copy = ReadableCopy::of(
            '<section><h1>Title</h1><p>New</p><img src="images/a.jpg" alt="A"><div><p>Here are some words.</p></div>'
            . '<p>More.</p></section><section><h2>End</h2></section>'
        );

        self::assertSame(
            "<h2>Title</h2>\n<p>New</p>\n<p><img src=\"images/a.jpg\" alt=\"A\"></p>\n<p>Here are some words.</p>",
            $copy['intro']
        );
        self::assertSame("<p>More.</p>\n<h2>End</h2>", $copy['rest']);
    }

    /**
     * @dataProvider withoutRest
     */
    public function testWithoutARestThereIsNoReadMore(string $html, string $intro): void
    {
        self::assertSame(['intro' => $intro, 'rest' => ''], ReadableCopy::of($html));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function withoutRest(): array
    {
        return [
            'nothing'              => ['', ''],
            'only empty elements'  => ['<section><div class="row"><p> </p></div></section>', ''],
            'no paragraph'         => ['<h2>A</h2><ul><li>B</li></ul>', "<h2>A</h2>\n<ul><li>B</li></ul>"],
            'only a short one'     => ['<p>Short</p><hr>', "<p>Short</p>\n<hr>"],
            'a button is not one'  => [
                '<p><a href="/a">A button with many words</a></p><h2>A</h2>',
                "<p><a href=\"/a\">A button with many words</a></p>\n<h2>A</h2>",
            ],
        ];
    }

    public function testWhatIsHiddenAtFirstCanBeRead(): void
    {
        $copy = self::copyOf('interactive');

        foreach (['Closed item', 'Hidden at first.', 'Flour and water.', 'What is &lt;in&gt; it', 'Winter'] as $text) {
            self::assertStringContainsString($text, $copy);
        }

        // Each tab has its own title above it.
        self::assertStringContainsString("<p><strong>Bikes</strong></p>\n<p>Bikes</p>", $copy);
        // What only makes sense with JavaScript is not there.
        self::assertStringNotContainsString('Previous slide', $copy);
        self::assertStringNotContainsString('Close</', $copy);
    }

    public function testVideosBecomeLinks(): void
    {
        $copy = self::copyOf('media');

        self::assertStringContainsString('<p><a href="images/film.mp4">A tour</a></p>', $copy);
        self::assertStringContainsString(
            '<p><a href="https://www.youtube.com/watch?v=M7lc1UVf-VE">About &quot;us&quot;</a></p>',
            $copy
        );
        self::assertStringNotContainsString('your IP address', $copy);
        self::assertStringNotContainsString('Enlarge image', $copy);
    }

    public function testRawHtmlLeavesItsTextButNoCode(): void
    {
        $copy = self::copyOf('html');

        self::assertStringContainsString('<td>A &amp; B</td>', $copy);
        self::assertStringNotContainsString('window.shown', $copy);
        self::assertStringNotContainsString('example.com', $copy);
    }

    public function testLinksStandNextToWords(): void
    {
        self::assertSame(
            '<p>See <a href="/menu">the menu</a>. <a href="/a">A</a> <a href="/b">B</a></p>',
            ReadableCopy::of('<p>See <a href="/menu">the menu</a>. <a href="/a">A</a><a href="/b">B</a></p>')['intro']
        );
    }

    /**
     * Raw HTML and the PHP of add-ons can contain anything. Joomla's filters do not run on the copy.
     *
     * @dataProvider unsafe
     */
    public function testNothingUnsafeGetsIn(string $html): void
    {
        $copy = implode('', ReadableCopy::of("$html<p>These words can be read.</p>"));

        self::assertStringContainsString('These words can be read.', $copy);
        self::assertDoesNotMatchRegularExpression('/script|onerror|onclick|data:|style=|<iframe|<svg|<form/i', $copy);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafe(): array
    {
        return [
            'script'            => ['<script>script</script>'],
            'event'             => ['<p onclick="a()"><img src="x" onerror="a()"></p>'],
            'address of a link' => ['<a href="javascript:a()">A</a>'],
            'with a line break' => ["<a href=\"java\nscript:a()\">A</a>"],
            'image as data'     => ['<img src="data:image/svg+xml,x">'],
            'style'             => ['<p style="position:fixed">A</p><style>b{}</style>'],
            'frame'             => ['<iframe src="x"></iframe>'],
            'svg'               => ['<svg><script>script</script><a href="javascript:a()"><text>x</text></a></svg>'],
            'form'              => ['<form action="x"><input name="password"></form>'],
            'closing tags'      => ['</p></div></body></html>'],
            'broken'            => ['<a href="x" <img src=x onerror=a()>'],
        ];
    }

    public function testEverySampleGivesSimpleHtml(): void
    {
        $registry = Registry::builtIn();
        $pages    = array_column(Templates::all(), 'page');

        foreach (glob(dirname(__DIR__) . '/fixtures/pages/*.json') ?: [] as $file) {
            $pages[] = (string) file_get_contents($file);
        }

        self::assertGreaterThan(12, count($pages));

        foreach ($pages as $json) {
            $html = (new PageRenderer($registry))->render((new PageReader($registry))->readStored($json));
            $copy = ReadableCopy::of($html);

            foreach ($copy as $part) {
                preg_match_all('/<([a-z0-9]+)((?: [a-z]+="[^"<>]*")*)>/', $part, $tags);
                self::assertSame([], array_values(array_diff($tags[1], self::ALLOWED)));
                preg_match_all('/ ([a-z]+)="/', implode('', $tags[2]), $attributes);
                self::assertSame([], array_values(array_diff($attributes[1], self::ATTRIBUTES)));
                // Nothing else looks like a tag.
                self::assertSame(
                    substr_count($part, '<'),
                    count($tags[0]) + preg_match_all('~</[a-z0-9]+>~', $part)
                );
            }

            // Made from the copy, it is the same again.
            $all = implode("\n", array_filter($copy));
            self::assertSame($all, implode("\n", array_filter(ReadableCopy::of($all))));
        }
    }

    public function testTextEditorsDoNotChangeTheFingerprint(): void
    {
        $text = "<h2>Title</h2>\n<p>Some <strong>bold</strong> words, <a href=\"/a?b=1&amp;c=2\">a link</a>.</p>\n"
            . '<table><tr><td>A</td></tr></table><p><img src="images/a.jpg" alt="A"></p>';
        $same = "<h2>Title</h2>\r\n<p>Some <b>bold</b> words,\r\n"
            . "<a href=\"a?b=1&#38;c=2\" title=\"\">a&nbsp;link</a>.</p>"
            . "\r\n<table>\r\n<tbody>\r\n<tr>\r\n<td>A</td>\r\n</tr>\r\n</tbody>\r\n</table>\r\n"
            . "<p><img src=\"images/a.jpg\" alt=\"A\" /></p>\r\n<p>&nbsp;</p>";

        self::assertSame(ReadableCopy::fingerprint($text), ReadableCopy::fingerprint($same));
    }

    /**
     * @dataProvider changes
     */
    public function testEveryRealChangeChangesTheFingerprint(string $changed): void
    {
        self::assertNotSame(
            ReadableCopy::fingerprint('<h2>A</h2><p>Some words, <a href="/a">a link</a>, <img src="a.jpg"></p>'),
            ReadableCopy::fingerprint($changed)
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function changes(): array
    {
        return [
            'a word'     => ['<h2>A</h2><p>Some word, <a href="/a">a link</a>, <img src="a.jpg"></p>'],
            'a heading'  => ['<h3>A</h3><p>Some words, <a href="/a">a link</a>, <img src="a.jpg"></p>'],
            'an address' => ['<h2>A</h2><p>Some words, <a href="/b">a link</a>, <img src="a.jpg"></p>'],
            'an image'   => ['<h2>A</h2><p>Some words, <a href="/a">a link</a>, <img src="b.jpg"></p>'],
            'bold'       => ['<h2>A</h2><p>Some <b>words</b>, <a href="/a">a link</a>, <img src="a.jpg"></p>'],
            'nothing'    => [''],
        ];
    }

    private static function copyOf(string $sample): string
    {
        $registry = Registry::builtIn();
        $json     = (string) file_get_contents(dirname(__DIR__) . "/fixtures/pages/$sample.json");

        return implode("\n", ReadableCopy::of(
            (new PageRenderer($registry))->render((new PageReader($registry))->readStored($json))
        ));
    }
}
