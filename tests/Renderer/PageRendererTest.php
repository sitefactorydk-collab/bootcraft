<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Renderer;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\Breakpoint;
use Sitefactory\SFPageBuilder\Elements\Definition;
use Sitefactory\SFPageBuilder\Elements\Node;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Elements\Setting\ChoiceType;
use Sitefactory\SFPageBuilder\Renderer\LinkResolver;
use Sitefactory\SFPageBuilder\Renderer\PageRenderer;

final class PageRendererTest extends TestCase
{
    /**
     * @dataProvider samplePages
     */
    public function testSamplePages(string $file): void
    {
        $registry = Registry::builtIn();
        $page     = (new PageReader($registry))->read((string) file_get_contents($file), mayUseHtml: true);
        $expected = rtrim((string) file_get_contents(substr($file, 0, -5) . '.html'), "\n");

        self::assertSame($expected, (new PageRenderer($registry))->render($page));

        $css = substr($file, 0, -5) . '.css';

        self::assertSame(
            is_file($css) ? rtrim((string) file_get_contents($css), "\n") : '',
            (new PageRenderer($registry))->css($page)
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function samplePages(): iterable
    {
        foreach (glob(dirname(__DIR__) . '/fixtures/pages/*.json') ?: [] as $file) {
            yield basename($file, '.json') => [$file];
        }
    }

    /**
     * Uses every option of every built-in element at every screen size.
     */
    public function testEveryClassExistsInBootstrap(): void
    {
        $registry  = Registry::builtIn();
        $renderer  = new PageRenderer($registry);
        $bootstrap = file(dirname(__DIR__) . '/fixtures/bootstrap-5.3-classes.txt', FILE_IGNORE_NEW_LINES);
        $used      = [];

        foreach ($registry->all() as $definition) {
            $props = [];

            foreach ($definition->settings as $name => $setting) {
                $props[$name] = $setting->normalise($setting->example ?? $setting->default);
            }

            foreach ($definition->settings as $name => $setting) {
                foreach ($setting->type instanceof ChoiceType ? $setting->type->values() : [] as $value) {
                    $value = $setting->responsive ? array_fill_keys(Breakpoint::ALL, $value) : $value;

                    // Combined with both button styles, because the colour depends on it.
                    foreach (['solid', 'outline'] as $style) {
                        $extra = isset($definition->settings['style']) && $name !== 'style' ? ['style' => $style] : [];
                        $node  = new Node('a', $definition->type, 1, [$name => $value] + $extra + $props, []);
                        preg_match_all('/class="([^"]*)"/', $renderer->render(new Page([$node])), $matches);

                        foreach ($matches[1] as $classes) {
                            $used += array_flip(explode(' ', $classes));
                        }
                    }
                }
            }
        }

        self::assertGreaterThan(150, count($used));

        // Our own classes are in the style sheets of the elements.
        $own = implode('', array_map(
            file_get_contents(...),
            glob(dirname(__DIR__, 2) . '/packages/elements/assets/*.css') ?: []
        ));
        $unknown = array_filter(
            array_diff(array_map('strval', array_keys($used)), $bootstrap),
            static fn (string $class): bool => !preg_match('/^sfpb-/', $class)
                || !preg_match('/\\.' . preg_quote($class, '/') . '(?![\w-])/', $own)
        );

        self::assertSame([], array_values($unknown));
    }

    /**
     * The renderer must be safe on its own, so this skips the page reader and its checks.
     */
    public function testUncheckedValuesAreEscaped(): void
    {
        $attack = '"><script>alert(1)</script><p title=\'';
        $size   = ['base' => $attack, 'md' => $attack];
        $new    = static fn (string $type, array $props, array $children = []): Node
            => new Node($attack, $type, 1, $props, $children);

        $page = new Page([$new('row', ['gap' => ['base' => 'none']] + [
            'verticalAlign'   => $size,
            'horizontalAlign' => $size,
        ], [
            $new('column', ['span' => $size]),
            $new('heading', ['text' => $attack, 'level' => 1, 'align' => $size]),
            $new('text', ['content' => "<p title=\"$attack\">a</p>$attack", 'align' => $size]),
            $new('button', [
                'label' => $attack,
                'link'  => ['url' => $attack, 'newTab' => true],
                'color' => $attack,
                'style' => 'solid',
                'size'  => 'medium',
            ]),
            $new('button', [
                'label' => 'x',
                'link'  => ['url' => 'javascript:alert(1)', 'newTab' => false],
                'color' => 'primary',
                'style' => 'solid',
                'size'  => 'medium',
            ]),
        ])]);

        $html = (new PageRenderer(Registry::builtIn()))->render($page);

        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('href', $html);
        // Only tags that a template or the rich text list allows, with only attributes that are expected.
        preg_match_all('/<[^>]*>/', $html, $tags);

        foreach ($tags[0] as $tag) {
            self::assertMatchesRegularExpression('~^<(/?(div|h1|p|a))( class="[^"<>]*")?>$~', $tag);
        }
    }

    public function testTheCmsCanChangeAddressesButNotMakeThemUnsafe(): void
    {
        $registry = Registry::builtIn();
        $page     = (new PageReader($registry))->read((string) json_encode(['schemaVersion' => 1, 'root' => [[
            'id' => 's', 'type' => 'section', 'version' => 1, 'props' => [], 'children' => [
                [
                    'id' => 'b', 'type' => 'button', 'version' => 1, 'children' => [],
                    'props' => ['label' => 'x', 'link' => ['url' => 'index.php?id=1']],
                ],
                [
                    'id' => 't', 'type' => 'text', 'version' => 1, 'children' => [],
                    'props' => ['content' => '<a href="index.php?id=1">y</a>'],
                ],
            ],
        ]]]));
        $render = static fn (string $address): string => (new PageRenderer(
            $registry,
            new class ($address) implements LinkResolver {
                public function __construct(private readonly string $address)
                {
                }

                public function resolve(string $url): string
                {
                    return $url === 'index.php?id=1' ? $this->address : '/unexpected';
                }
            }
        ))->render($page);

        self::assertSame(2, substr_count($render('/contact?a&"b'), ' href="/contact?a&amp;&quot;b"'));
        self::assertStringNotContainsString('href', $render('javascript:alert(1)'));
    }

    /**
     * Ids that point to another element cannot be checked in a definition, because it does not know the other one.
     */
    public function testEverythingThatPointsToAnIdFindsIt(): void
    {
        $registry = Registry::builtIn();
        $json     = (string) file_get_contents(dirname(__DIR__) . '/fixtures/pages/interactive.json');
        $html     = (new PageRenderer($registry))->render((new PageReader($registry))->read($json));

        preg_match_all('/ id="([^"]+)"/', $html, $ids);
        preg_match_all('/ (?:data-bs-target|data-bs-parent)="#([^"]+)"/', $html, $targets);
        preg_match_all('/ aria-(?:controls|labelledby)="([^"]+)"/', $html, $names);

        self::assertSame(array_unique($ids[1]), $ids[1]);
        self::assertGreaterThan(15, count($targets[1]) + count($names[1]));
        // This accordion lets several items be open, so they have no group.
        self::assertSame(
            ['sfpb-b1-group'],
            array_values(array_unique(array_diff([...$targets[1], ...$names[1]], $ids[1])))
        );
    }

    public function testTheFirstElementThatVisitorsGetIsTheCurrentOne(): void
    {
        $registry = Registry::builtIn();
        $slide    = static fn (string $id, string $type = 'slide'): array
            => ['id' => $id, 'type' => $type, 'version' => 1, 'props' => ['title' => $id], 'children' => []];
        $newer    = ['version' => 99] + $slide('gone');
        $page     = (new PageReader($registry))->readStored((string) json_encode(['schemaVersion' => 2, 'root' => [[
            'id' => 's', 'type' => 'section', 'version' => 1, 'props' => [], 'children' => [[
                'id' => 'c', 'type' => 'carousel', 'version' => 1, 'props' => [],
                'children' => [$newer, $slide('one'), $slide('two')],
            ]],
        ]]]));
        $html     = (new PageRenderer($registry))->render($page);

        self::assertStringNotContainsString('gone', $html);
        self::assertStringContainsString('<div class="carousel-item active" role="group" aria-label="one">', $html);
        self::assertStringContainsString('data-bs-slide-to="0" aria-label="one" aria-current="true"', $html);
        self::assertStringContainsString('data-bs-slide-to="1" aria-label="two"></button>', $html);
        self::assertSame(1, substr_count($html, 'carousel-item active'));
    }

    public function testElementsOfMissingAddOnsAreLeftOut(): void
    {
        $json = '{"schemaVersion":1,"root":[{"id":"s","type":"section","version":1,"props":{},"children":['
            . '{"id":"a","type":"vendor/faq","version":1,"props":{"text":"secret"},"children":[]},'
            . '{"id":"b","type":"heading","version":1,"props":{"text":"Still here"},"children":[]}]}]}';
        $registry = Registry::builtIn();

        self::assertSame(
            '<section><div class="container"><h2>Still here</h2></div></section>',
            (new PageRenderer($registry))->render((new PageReader($registry))->readStored($json))
        );
    }

    public function testAnElementCanBeMadeFromDataAlone(): void
    {
        $registry = Registry::builtIn();
        $registry->add(Definition::fromFile(dirname(__DIR__) . '/fixtures/addon/notice.json'));

        self::assertSame(
            '<section><div class="container"><div class="alert alert-danger p-3 p-lg-5" role="alert" '
            . 'aria-label="Closed &quot;today&quot;"><strong>Closed &quot;today&quot;</strong><hr><div>'
            . '<h3>Back tomorrow</h3></div></div>' . "\n"
            . '<div class="alert alert-info p-0"><div></div></div></div></section>',
            $this->renderNotices($registry, [
                [3, [
                    'title'   => 'Closed "today"',
                    'tone'    => 'danger',
                    'padding' => ['lg' => 5, 'base' => 3],
                    'divider' => true,
                ]],
                [3, ['padding' => ['base' => 0]]],
            ])
        );
    }

    public function testOldVersionsAreMigrated(): void
    {
        $registry = Registry::builtIn();
        $registry->add(Definition::fromFile(dirname(__DIR__) . '/fixtures/addon/notice.json'));

        // Version 1 called the tone "colour", and had a shadow. Version 2 had one padding for all screens, and
        // always showed the divider.
        self::assertSame(
            '<section><div class="container"><div class="alert alert-danger p-2" role="alert"><hr><div>'
            . '<h3>Back tomorrow</h3></div></div>' . "\n"
            . '<div class="alert alert-info p-4"><hr><div></div></div></div></section>',
            $this->renderNotices($registry, [
                [1, ['colour' => 'red', 'shadow' => true, 'padding' => 2]],
                [2, ['tone' => 'info', 'padding' => 4]],
            ])
        );
    }

    /**
     * @param list<array{int, array<string, mixed>}> $notices Version and settings. The first one gets a heading.
     */
    private function renderNotices(Registry $registry, array $notices): string
    {
        $children = [];
        $heading  = [
            'id' => 'h', 'type' => 'heading', 'version' => 1, 'props' => ['text' => 'Back tomorrow', 'level' => 3],
            'children' => [],
        ];

        foreach ($notices as $i => [$version, $props]) {
            $children[] = [
                'id' => "n$i", 'type' => 'example/notice', 'version' => $version, 'props' => $props,
                'children' => $i === 0 ? [$heading] : [],
            ];
        }

        $page = (new PageReader($registry))->read((string) json_encode(['schemaVersion' => 1, 'root' => [
            ['id' => 's', 'type' => 'section', 'version' => 1, 'props' => [], 'children' => $children],
        ]]));

        foreach (json_decode($page->toJson())->root[0]->children as $saved) {
            self::assertSame(3, $saved->version);
        }

        return (new PageRenderer($registry))->render($page);
    }
}
