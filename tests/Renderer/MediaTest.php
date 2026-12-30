<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Renderer;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\Definition;
use Sitefactory\SFPageBuilder\Elements\Node;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Renderer\MediaResolver;
use Sitefactory\SFPageBuilder\Renderer\PageRenderer;

/**
 * Images, videos and background images as visitors get them.
 */
final class MediaTest extends TestCase
{
    public function testTheCmsDecidesWhereFilesAre(): void
    {
        $html = self::render('image', ['image' => self::image('images/a.jpg')], self::folder('/sub/'));
        self::assertStringContainsString(' src="/sub/images/a.jpg"', $html);

        $html = self::render(
            'gallery',
            ['images' => [['image' => self::image('images/a.jpg'), 'alt' => 'A', 'caption' => '']]],
            self::folder('/sub/')
        );
        self::assertStringContainsString('<a href="/sub/images/a.jpg"><img', $html);
        self::assertStringContainsString(' src="/sub/images/a.jpg"', $html);

        $node = new Node('a', 'section', 1, ['container' => 'fixed'], [], styles: [
            'backgroundImage' => ['base' => 'images/a.jpg'],
        ]);
        $css  = (new PageRenderer(Registry::builtIn(), media: self::folder('/sub/')))->css(new Page([$node]));
        self::assertStringContainsString('background-image:url("/sub/images/a.jpg");', $css);
    }

    /**
     * The renderer must be safe on its own, so this skips the page reader and its checks.
     *
     * @dataProvider unsafe
     */
    public function testUnsafeAddressesAreLeftOut(string $address): void
    {
        self::assertStringNotContainsString('<img', self::render('image', ['image' => self::image($address)]));
        self::assertStringNotContainsString('<video', self::render('video', ['file' => ['src' => $address]]));
        self::assertStringNotContainsString(
            'poster',
            self::render('video', ['file' => ['src' => 'a.mp4'], 'poster' => self::image($address)])
        );
        self::assertStringNotContainsString(
            'url(',
            (new PageRenderer(Registry::builtIn()))->css(new Page([
                new Node('a', 'section', 1, ['container' => 'fixed'], [], styles: [
                    'backgroundImage' => ['base' => $address],
                ]),
            ]))
        );

        // Neither can the CMS make one unsafe.
        self::assertStringNotContainsString(
            '<img',
            self::render('image', ['image' => self::image('images/a.jpg')], self::folder($address . ' '))
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafe(): iterable
    {
        yield 'script'     => ['javascript:alert(1)'];
        yield 'data'       => ['data:text/html,x'];
        yield 'space'      => ['a.jpg" onload="alert(1)'];
        yield 'line break' => ["a.jpg\n}body{color:red"];
        yield 'backslash'  => ['\\\\example.com\\a.jpg'];
    }

    public function testNothingInAnAddressCanEndTheStyleSheet(): void
    {
        $node = new Node('a', 'section', 1, ['container' => 'fixed'], [], styles: [
            'backgroundImage' => ['base' => 'a");}</style><script>alert(1)</script>'],
        ]);
        $css  = (new PageRenderer(Registry::builtIn()))->css(new Page([$node]));

        self::assertStringContainsString('url("a%22%29;}%3C/style%3E%3Cscript%3Ealert%281%29%3C/script%3E")', $css);
        self::assertStringNotContainsString('<', $css);
    }

    /**
     * Until the visitor agrees, the browser must not contact anybody else. Links are fine: nobody follows them by
     * accident.
     */
    public function testVideosLoadNothingFromOtherCompanies(): void
    {
        $elsewhere = 'https://example.com/a';

        foreach (['youtube:M7lc1UVf-VE', 'vimeo:76979871'] as $embed) {
            $html = self::render('video', [
                'source' => 'external',
                'embed'  => $embed,
                'poster' => self::image($elsewhere),
            ]);

            self::assertStringContainsString('data-video="' . $embed . '"', $html);
            self::assertDoesNotMatchRegularExpression('~<(iframe|script|link|video|img)|(src|poster)=~', $html);
            self::assertSame(1, preg_match_all('~https?://~', $html));
            self::assertMatchesRegularExpression('~<a href="https://(www\.youtube|vimeo)\.com/~', $html);
        }

        $html = self::render('video', [
            'file'     => ['src' => 'a.mp4'],
            'poster'   => self::image($elsewhere),
            'captions' => ['src' => $elsewhere],
        ]);
        self::assertStringContainsString('<video', $html);
        self::assertStringNotContainsString('example.com', $html);
    }

    public function testOnlyVideosOfKnownProvidersAreShown(): void
    {
        $html = self::render('video', ['source' => 'external', 'embed' => 'https://example.com/"><script>']);

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('href=', $html);
        self::assertStringContainsString('<strong></strong>', $html);
    }

    /**
     * @param array<string, mixed> $props
     */
    private static function render(string $type, array $props, ?MediaResolver $media = null): string
    {
        $registry   = Registry::builtIn();
        $definition = $registry->get($type);
        assert($definition instanceof Definition);
        $defaults = array_map(
            static fn ($setting): mixed => $setting->normalise($setting->default),
            $definition->settings
        );
        $page = new Page([new Node('a', $type, 1, $props + $defaults, [])]);

        return ($media === null ? new PageRenderer($registry) : new PageRenderer($registry, media: $media))
            ->render($page);
    }

    /**
     * @return array{src: string, width: int, height: int}
     */
    private static function image(string $address): array
    {
        return ['src' => $address, 'width' => 0, 'height' => 0];
    }

    private static function folder(string $folder): MediaResolver
    {
        return new class ($folder) implements MediaResolver {
            public function __construct(private readonly string $folder)
            {
            }

            public function resolveMedia(string $address): string
            {
                return $this->folder . $address;
            }
        };
    }
}
