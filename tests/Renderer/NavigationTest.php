<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Renderer;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\Definition;
use Sitefactory\Bootcraft\Elements\InvalidDefinition;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Renderer\MenuEntry;
use Sitefactory\Bootcraft\Renderer\Navigation;
use Sitefactory\Bootcraft\Renderer\PageRenderer;

/**
 * The elements that show a menu of the CMS, and the way to the home page.
 */
final class NavigationTest extends TestCase
{
    public function testAMenuHasLinksAndButtonsForSubmenus(): void
    {
        $arrow = '<span class="bootcraft-menu-arrow" aria-hidden="true"></span>';

        self::assertStringContainsString(
            '<ul class="bootcraft-menu-list">'
            . '<li class="bootcraft-menu-entry bootcraft-menu-active">'
            . '<a class="bootcraft-menu-link" href="/" aria-current="page">Home</a></li>'
            . '<li class="bootcraft-menu-entry bootcraft-menu-active">'
            . '<a class="bootcraft-menu-link" href="/a?b=1&amp;c=2">A &amp; &lt;b&gt;</a>'
            . '<button class="bootcraft-menu-toggle" type="button" aria-expanded="false"'
            . ' aria-controls="bootcraft-e1-menu-1" aria-label="A &amp; &lt;b&gt;">' . $arrow . '</button>'
            . '<ul class="bootcraft-menu-list" id="bootcraft-e1-menu-1">'
            . '<li class="bootcraft-menu-entry bootcraft-menu-active">'
            . '<button class="bootcraft-menu-toggle bootcraft-menu-link" type="button" aria-expanded="false"'
            . ' aria-controls="bootcraft-e1-menu-1-0">Below' . $arrow . '</button>'
            . '<ul class="bootcraft-menu-list" id="bootcraft-e1-menu-1-0">'
            . '<li class="bootcraft-menu-entry bootcraft-menu-active">'
            . '<a class="bootcraft-menu-link" href="/deep" target="_blank" rel="noopener">Deep</a></li>'
            . '</ul></li></ul></li>'
            . '<li class="bootcraft-menu-entry"><span class="bootcraft-menu-link">Not safe</span></li></ul>',
            self::render('menu', ['menu' => 'main'])
        );
    }

    public function testSubmenusCanBeLeftOut(): void
    {
        $html = self::render('menu', ['menu' => 'main', 'submenus' => false, 'button' => 'never']);

        self::assertStringNotContainsString('<button', $html);
        self::assertStringNotContainsString('Below', $html);
        // What is open below it is still the way to this page.
        self::assertSame(2, substr_count($html, 'bootcraft-menu-active'));
    }

    public function testTheMenuAndItsButtonHaveNames(): void
    {
        $html = self::render('menu', ['menu' => 'main', 'label' => 'Shop', 'buttonText' => 'Open']);

        self::assertStringContainsString('aria-label="Shop"', $html);
        self::assertStringContainsString('aria-controls="bootcraft-e1-panel"', $html);
        self::assertStringContainsString('<span>Open</span>', $html);
        self::assertStringNotContainsString('visually-hidden', $html);
        self::assertStringContainsString(
            '<span class="visually-hidden">Shop</span>',
            self::render('menu', ['menu' => 'main', 'label' => 'Shop', 'buttonText' => ''])
        );
    }

    /**
     * @dataProvider withoutEntries
     */
    public function testWithoutEntriesNothingIsLeft(string $name): void
    {
        self::assertSame(self::around(''), self::render('menu', ['menu' => $name]));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function withoutEntries(): array
    {
        return ['not chosen' => [''], 'deleted' => ['deleted']];
    }

    public function testWhereMenusAreNotKnownNothingIsShown(): void
    {
        $page = self::page('menu', ['menu' => 'main']);

        self::assertSame(self::around(''), (new PageRenderer(Registry::builtIn()))->render($page));
    }

    public function testItKeepsItsMenusForOtherElements(): void
    {
        $page = self::page('menu', ['menu' => 'main']);

        self::assertStringContainsString('Deep', self::renderer()->with(Registry::builtIn())->render($page));
    }

    /**
     * @dataProvider logos
     *
     * @param array<string, mixed> $props
     */
    public function testALogoLeadsToTheHomePage(array $props, string $expected): void
    {
        $html = self::render('logo', $props);

        self::assertStringContainsString('<a class="bootcraft-logo-link" href="/en/">' . $expected . '</a>', $html);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function logos(): array
    {
        $image = ['src' => 'images/a.svg', 'width' => 0, 'height' => 0];

        return [
            'only a name'          => [['name' => 'A & B'], '<span>A &amp; B</span>'],
            'a picture'            => [
                ['name' => 'A', 'image' => $image],
                '<img alt="A" src="images/a.svg">',
            ],
            'a picture and a name' => [
                ['name' => 'A', 'image' => $image, 'showName' => true],
                '<img alt="" src="images/a.svg"><span>A</span>',
            ],
        ];
    }

    public function testALogoWithoutANameIsNotShown(): void
    {
        self::assertSame(self::around(''), self::render('logo', ['name' => ' ']));
    }

    /**
     * @dataProvider names
     */
    public function testOnlyNamesAreAccepted(mixed $name, bool $isValid): void
    {
        if (!$isValid) {
            $this->expectException(InvalidPage::class);
        }

        $page = self::page('menu', ['menu' => $name]);
        self::assertSame($name, $page->root[0]->children[0]->props['menu']);
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function names(): array
    {
        return [
            'a name'           => ['main-menu_2', true],
            'another language' => ['Menü 1.0', true],
            'a tag'            => ['<b>', false],
            'a line break'     => ["main\n", false],
            'a number'         => [5, false],
            'too long'         => [str_repeat('a', 256), false],
        ];
    }

    /**
     * @dataProvider wrongDefinitions
     *
     * @param array<string, mixed> $changes
     */
    public function testWrongDefinitionsAreRefused(string $type, array $changes, string $message): void
    {
        $file = dirname(__DIR__, 2) . "/packages/elements/definitions/$type.json";
        $data = json_decode((string) file_get_contents($file), true);
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage($message);

        Definition::fromArray($changes + $data);
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function wrongDefinitions(): array
    {
        $list = ['menuList' => 'menu', 'submenus' => 'submenus'];

        return [
            'an add-on with a menu'      => ['menu', ['type' => 'vendor/menu'], 'can have menus'],
            'an add-on with a home link' => ['logo', ['type' => 'vendor/logo'], 'home'],
            'a list inside a paragraph'  => [
                'menu', ['template' => ['tag' => 'p', 'content' => [$list]]], 'directly inside',
            ],
            'a list inside a button'     => [
                'menu', ['template' => ['tag' => 'button', 'content' => [$list]]], 'directly inside',
            ],
            'not a menu'                 => [
                'menu', ['template' => ['tag' => 'nav', 'content' => [['menuList' => 'label'] + $list]]], 'type',
            ],
            'a tag for not a menu'       => ['menu', ['template' => ['tag' => 'nav', 'menu' => 'label']], 'type'],
            'home on another tag'        => ['logo', ['template' => ['tag' => 'div', 'home' => true]], '"home"'],
            'home is false'              => ['logo', ['template' => ['tag' => 'a', 'home' => false]], '"home"'],
            'empty is false'             => [
                'logo',
                ['template' => ['tag' => 'div', 'if' => ['setting' => 'name', 'empty' => false]]],
                '/empty must be true',
            ],
            'empty next to another one'  => [
                'logo',
                ['template' => ['tag' => 'div', 'if' => ['setting' => 'showName', 'is' => true, 'empty' => true]]],
                '/empty must be true',
            ],
        ];
    }

    private static function renderer(): PageRenderer
    {
        return new PageRenderer(Registry::builtIn(), navigation: new class () implements Navigation {
            public function menu(string $name): array
            {
                return $name !== 'main' ? [] : [
                    new MenuEntry('Home', '/', isCurrent: true),
                    new MenuEntry('A & <b>', '/a?b=1&c=2', entries: [
                        new MenuEntry('Below', entries: [new MenuEntry('Deep', '/deep', false, true, true)]),
                    ]),
                    new MenuEntry('Not safe', 'javascript:x()'),
                ];
            }

            public function home(): string
            {
                return '/en/';
            }
        });
    }

    /**
     * @param array<string, mixed> $props
     */
    private static function render(string $type, array $props): string
    {
        return self::renderer()->render(self::page($type, $props));
    }

    /**
     * @param array<string, mixed> $props
     */
    private static function page(string $type, array $props): Page
    {
        $element = ['id' => 'e1', 'type' => $type, 'version' => 1, 'props' => $props, 'children' => []];

        return (new PageReader(Registry::builtIn()))->read((string) json_encode(['schemaVersion' => 2, 'root' => [[
            'id' => 's1', 'type' => 'section', 'version' => 1, 'props' => (object) [], 'children' => [$element],
        ]]]));
    }

    private static function around(string $html): string
    {
        return "<section><div class=\"container\">$html</div></section>";
    }
}
