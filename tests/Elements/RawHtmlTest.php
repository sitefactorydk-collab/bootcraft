<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\Definition;
use Sitefactory\SFPageBuilder\Elements\InvalidDefinition;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Renderer\PageRenderer;

/**
 * Who may save raw HTML. Everything here is refused by default, so that a CMS that forgets to ask is safe.
 */
final class RawHtmlTest extends TestCase
{
    private const CODE = "<p onclick=\"a()\">A</p>\n<script>b()</script>";

    public function testItNeedsThePermission(): void
    {
        $page = self::page([self::html('h1')]);

        self::assertSame(['/root/0/children/0/props html_not_allowed'], self::problems($page));
        self::assertSame([], self::problems($page, mayUseHtml: true));
    }

    public function testAnEmptyOneIsRefusedToo(): void
    {
        self::assertCount(1, self::problems(self::page([self::html('h1', ['code' => ''])])));
    }

    /**
     * @dataProvider allowedChanges
     *
     * @param list<array<string, mixed>> $children
     */
    public function testOthersCanWorkOnThePage(array $children): void
    {
        self::assertSame([], self::problems(self::page($children), self::saved()));
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function allowedChanges(): iterable
    {
        $text = ['id' => 't1', 'type' => 'heading', 'version' => 1, 'props' => ['text' => 'New'], 'children' => []];

        yield 'nothing' => [[self::html('h1'), self::html('h2', ['code' => 'B'])]];
        yield 'another element is added' => [[$text, self::html('h1'), self::html('h2', ['code' => 'B'])]];
        yield 'another order' => [[self::html('h2', ['code' => 'B']), self::html('h1')]];
        yield 'moved into a column' => [[self::html('h1'), self::around(self::html('h2', ['code' => 'B']))]];
        yield 'deleted' => [[self::html('h2', ['code' => 'B'])]];
        yield 'another look' => [[self::html('h1') + ['styles' => ['marginTop' => ['base' => 10]]]]];
        yield 'defaults left out' => [[['props' => ['title' => 'Widget', 'code' => self::CODE]] + self::html('h1')]];
        yield 'other line breaks' => [[self::html('h1', ['code' => str_replace("\n", "\r\n", self::CODE)])]];
    }

    /**
     * @dataProvider refusedChanges
     *
     * @param list<array<string, mixed>> $children
     */
    public function testButNotChangeIt(array $children): void
    {
        $problems = self::problems(self::page($children), self::saved());

        self::assertNotSame([], $problems);
        self::assertStringContainsString('html_not_allowed', implode(' ', $problems));
        self::assertStringNotContainsString(
            'html_not_allowed',
            implode(' ', self::problems(self::page($children), self::saved(), true))
        );
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>}>
     */
    public static function refusedChanges(): iterable
    {
        yield 'other code' => [[self::html('h1', ['code' => self::CODE . ' '])]];
        yield 'no code' => [[self::html('h1', ['code' => ''])]];
        yield 'visitors are not asked any more' => [[self::html('h1', ['askFirst' => false])]];
        yield 'another explanation for visitors' => [[self::html('h1', ['consentText' => 'Harmless'])]];
        yield 'a copy' => [[self::html('h1'), self::html('h3')]];
        yield 'the code of the other one' => [[self::html('h1', ['code' => 'B'])]];
        yield 'two are swapped' => [[self::html('h1', ['code' => 'B']), self::html('h2')]];
        yield 'the same id twice' => [[self::html('h1'), self::html('h1', ['code' => 'C'])]];
        yield 'the id of another element' => [[self::html('s0')]];
        yield 'deep inside' => [[self::around(self::around(self::html('h9'), 'x'), 'y')]];
        yield 'an older version' => [[['version' => 0] + self::html('h1')]];
        yield 'no settings' => [[['props' => []] + self::html('h1')]];
    }

    /**
     * What a page holds counts, not what it held at some time, and not what another page holds.
     */
    public function testOnlyTheSavedPageCounts(): void
    {
        $page = self::page([self::html('h1')]);

        self::assertCount(1, self::problems($page, self::read(self::page([]))));
        self::assertCount(1, self::problems($page, null));
    }

    /**
     * One reader can be used for several pages. The permission must not stay from the one before.
     */
    public function testThePermissionCountsForOnePage(): void
    {
        $reader = new PageReader(Registry::builtIn());
        $page   = self::page([self::html('h1')]);
        $reader->read($page, mayUseHtml: true);

        $this->expectException(InvalidPage::class);
        $reader->read($page);
    }

    public function testItIsShownAsItIs(): void
    {
        $html = (new PageRenderer(Registry::builtIn()))->render(self::read(self::page([
            self::html('h1', ['askFirst' => false]),
        ])));

        self::assertStringContainsString('<div class="sfpb-html">' . self::CODE . '</div>', $html);
    }

    public function testNothingOfItIsHtmlBeforeTheVisitorAgrees(): void
    {
        $html = (new PageRenderer(Registry::builtIn()))->render(self::read(self::page([
            self::html('h1', ['code' => "\"'></div><script>a()</script><img src=//example.com/a.png>"]),
        ])));

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('data-code="&quot;&apos;&gt;&lt;/div&gt;&lt;script&gt;a()', $html);
    }

    /**
     * @dataProvider others
     */
    public function testOnlyOurOwnElementsCanHaveIt(string $type): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage('only elements of the page builder itself can have raw HTML');
        Definition::fromArray(self::definition($type, ['type' => 'html', 'maxLength' => 100, 'default' => '']));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function others(): array
    {
        return ['add-on' => ['vendor/widget'], 'made on the website' => ['custom/widget']];
    }

    public function testAnotherSettingCannotBeShownAsRawHtml(): void
    {
        $definition                        = self::definition('widget', [
            'type' => 'text', 'maxLength' => 100, 'default' => '',
        ]);
        $definition['settings']['another'] = [
            'type' => 'html', 'title' => 'Another', 'description' => 'Raw', 'maxLength' => 9, 'default' => '',
        ];

        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage('the setting code has a type that cannot be used here');
        Definition::fromArray($definition);
    }

    public function testListsCannotHoldIt(): void
    {
        $code = ['type' => 'html', 'title' => 'Code', 'description' => 'Raw', 'maxLength' => 100, 'default' => ''];

        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage('a list cannot hold raw HTML');
        Definition::fromArray(self::definition('widget', [
            'type' => 'list', 'maxItems' => 3, 'default' => [],
            'item' => ['title' => 'One', 'settings' => ['a' => $code]],
        ]));
    }

    /**
     * @param array<string, mixed> $setting
     *
     * @return array<string, mixed>
     */
    private static function definition(string $type, array $setting): array
    {
        return [
            'type'        => $type,
            'version'     => 1,
            'title'       => 'Widget',
            'description' => 'A widget',
            'group'       => 'content',
            'children'    => [],
            'settings'    => ['code' => $setting + ['title' => 'Code', 'description' => 'The code']],
            'template'    => ['tag' => 'div', 'content' => [['html' => 'code']]],
        ];
    }

    /**
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     */
    private static function html(string $id, array $props = []): array
    {
        return [
            'id'       => $id,
            'type'     => 'html',
            'version'  => 1,
            'props'    => $props + ['code' => self::CODE, 'title' => 'Widget'],
            'children' => [],
        ];
    }

    /**
     * @param array<string, mixed> $element
     *
     * @return array<string, mixed>
     */
    private static function around(array $element, string $id = 'c'): array
    {
        $column = ['id' => $id . '1', 'type' => 'column', 'version' => 1, 'props' => [], 'children' => [$element]];

        return ['id' => $id . '0', 'type' => 'row', 'version' => 1, 'props' => [], 'children' => [$column]];
    }

    private static function saved(): Page
    {
        // As a CMS does it: read again from what is stored.
        return (new PageReader(Registry::builtIn()))->readStored(self::read(self::page([
            self::html('h1'),
            self::html('h2', ['code' => 'B']),
        ]))->toJson());
    }

    private static function read(string $json): Page
    {
        return (new PageReader(Registry::builtIn()))->read($json, mayUseHtml: true);
    }

    /**
     * @return string[]
     */
    private static function problems(string $json, ?Page $before = null, bool $mayUseHtml = false): array
    {
        try {
            (new PageReader(Registry::builtIn()))->read($json, $before, null, $mayUseHtml);
        } catch (InvalidPage $e) {
            return array_map(static fn ($problem): string => "$problem->path $problem->code", $e->problems);
        }

        return [];
    }

    /**
     * @param list<array<string, mixed>> $children
     */
    private static function page(array $children): string
    {
        return json_encode(['schemaVersion' => 2, 'root' => [
            ['id' => 's0', 'type' => 'section', 'version' => 1, 'props' => [], 'children' => $children],
        ]], JSON_THROW_ON_ERROR);
    }
}
