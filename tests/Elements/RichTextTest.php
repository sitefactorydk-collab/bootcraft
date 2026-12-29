<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\RichText;

final class RichTextTest extends TestCase
{
    /**
     * @dataProvider texts
     */
    public function testClean(string $html, string $expected, bool $hasProblems = true): void
    {
        self::assertSame($expected, RichText::clean($html));
        self::assertSame($hasProblems, RichText::problems($html) !== []);
        self::assertSame([], RichText::problems($expected), 'The result is clean');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2?: bool}>
     */
    public static function texts(): array
    {
        $noProblems = false;

        return [
            'empty'               => ['', '', $noProblems],
            'plain text'          => ['a & b', 'a &amp; b', $noProblems],
            'letters and emoji'   => ['<p>æøå ü 😀</p>', '<p>æøå ü 😀</p>', $noProblems],
            'escaped markup'      => ['&lt;script&gt;', '&lt;script&gt;', $noProblems],
            'escaped twice'       => ['&amp;lt;b&amp;gt;', '&amp;lt;b&amp;gt;', $noProblems],
            'list'                => ['<ol start="3"><li>a</li></ol>', '<ol start="3"><li>a</li></ol>', $noProblems],
            'link'                => ['<a href="/a?b=1&amp;c">x</a>', '<a href="/a?b=1&amp;c">x</a>', $noProblems],
            'new tab'             => [
                '<a href="/a" target="_blank" rel="opener">x</a>',
                '<a href="/a" target="_blank" rel="noopener">x</a>',
                $noProblems,
            ],
            'other target'        => ['<a href="/a" target="top">x</a>', '<a href="/a">x</a>'],
            'script'              => ['a<script>alert(1)</script>b', 'ab'],
            'split script'        => ['<scr</body>ipt>alert(1)</scr</body>ipt>', ''],
            'unknown tag'         => ['<p><font color="red">a</font></p>', '<p>a</p>'],
            'event handler'       => ['<p onclick="alert(1)">a</p>', '<p>a</p>'],
            'image'               => ['<img src=x onerror=alert(1)>a', 'a'],
            'svg'                 => ['<svg><style><img src=x onerror=alert(1)></style></svg>a', 'a'],
            'javascript'          => ['<a href="javascript:alert(1)">x</a>', '<a>x</a>'],
            'encoded javascript'  => ['<a href="jav&#x09;ascript:alert(1)">x</a>', '<a>x</a>'],
            'comment'             => ['a<!-- b -->c', 'ac'],
            'stray end of page'   => ['<p>a</p></body></html><p>b</p>', '<p>a</p><p>b</p>'],
            'handler on body'     => ['<body onload="alert(1)">a', 'a'],
            'bad list start'      => ['<ol start="x"><li>a</li></ol>', '<ol><li>a</li></ol>'],
        ];
    }

    public function testAddressesAreResolvedAndCheckedAgain(): void
    {
        $html = '<a href="/a">x</a>';

        self::assertSame('<a href="/b">x</a>', RichText::clean($html, static fn (string $url): string => '/b'));
        self::assertSame('<a>x</a>', RichText::clean($html, static fn (string $url): string => 'javascript:1'));
    }

    public function testIsEmpty(): void
    {
        self::assertTrue(RichText::isEmpty('<p> &nbsp;<br></p>'));
        self::assertTrue(RichText::isEmpty('<script>a</script>'));
        self::assertFalse(RichText::isEmpty('<p>0</p>'));
    }
}
