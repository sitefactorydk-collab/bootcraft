<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\CustomElement;
use Sitefactory\SFPageBuilder\Elements\InvalidDefinition;
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Registry;
use stdClass;

final class CustomElementTest extends TestCase
{
    public function testItSurvivesExportAndImport(): void
    {
        $element = $this->make(['settings' => ['text' => self::text()], 'template' => [
            'tag' => 'p', 'attributes' => new stdClass(), 'content' => [['text' => 'text']],
        ]], '.custom-x { color: red }', 'a();');

        self::assertSame(['custom/x', 1], [$element->definition->type, $element->definition->version]);
        self::assertStringContainsString('"attributes":{}', $element->toJson());

        foreach ([false, true] as $isPretty) {
            $copy = CustomElement::fromJson($element->toJson($isPretty));
            self::assertSame($element->toJson(), $copy->toJson());
            self::assertSame(['.custom-x { color: red }', 'a();'], [$copy->style, $copy->script]);
        }
    }

    /**
     * @dataProvider files
     */
    public function testBadFilesAreRefused(string $file, string $reason): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageMatches("~$reason~");
        CustomElement::fromJson($file);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function files(): array
    {
        $file = static fn (array $changes, array $definition = []): string => (string) json_encode($changes + [
            'format' => 'sf-page-builder-element', 'formatVersion' => 1, 'css' => '', 'script' => '',
            'definition' => $definition + self::design() + [
                'type' => 'custom/x', 'version' => 1, 'group' => 'content', 'children' => [],
            ],
        ]);

        return [
            'no JSON'             => ['{', 'not valid JSON'],
            'something else'      => ['{"a": 1}', 'does not hold an element'],
            'a page'              => ['{"schemaVersion":1,"root":[]}', 'does not hold an element'],
            'a newer format'      => [$file(['formatVersion' => 2]), 'newer version'],
            'an unknown key'      => [$file(['php' => '<?php']), 'unknown keys: php'],
            'css that is no text' => [$file(['css' => []]), 'damaged'],
            'another vendor'      => [$file([], ['type' => 'example/faq']), 'must start with custom/'],
            'a built-in element'  => [$file([], ['type' => 'heading']), 'must start with custom/'],
            'files'               => [$file([], ['assets' => ['scripts' => ['a.js']]]), 'assets are not possible'],
            'bad css'             => [$file(['css' => 'body {}']), 'class of the element'],
            'too large'           => [str_repeat(' ', 1_000_001), 'too large'],
        ];
    }

    /**
     * @dataProvider forbidden
     *
     * @param array<string, mixed> $design
     */
    public function testTheRulesAreStricterThanForAddOns(array $design, string $script, string $reason): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageMatches("~$reason~");
        $this->make($design, '', $script);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function forbidden(): array
    {
        $template = static fn (array $template): array => ['template' => $template + ['tag' => 'div']];
        $inner    = static fn (array $node): array => $template(['content' => [$node]]);
        $list     = self::list(['name' => self::text(), 'inner' => self::list(['name' => self::text()])]);
        $lists    = ['settings' => ['a' => $list, 'b' => $list]];
        $input    = $inner(['tag' => 'input', 'attributes' => ['type' => 'text']]);

        return [
            'Bootstrap scripts'    => [
                $inner(['tag' => 'button', 'attributes' => ['data-bs-toggle' => 'modal']]), '', 'data-custom-x',
            ],
            'Joomla scripts'       => [
                $template(['attributes' => ['data-joomla-dialog' => '{}']]), '', 'data-custom-x',
            ],
            'data of others'       => [$template(['attributes' => ['data-custom-xy' => '']]), '', 'data-custom-x'],
            'event handlers'       => [$template(['attributes' => ['onclick' => 'a()']]), '', 'onclick is not valid'],
            'styles'               => [$template(['attributes' => ['style' => 'a']]), '', 'style is not valid'],
            'scripts as tags'      => [$inner(['tag' => 'script']), '', 'must be one of'],
            'frames'               => [$inner(['tag' => 'iframe']), '', 'must be one of'],
            'raw HTML'             => [$inner(['html' => 'text']), '', 'must have one of'],
            'an input'             => [$input, '', 'only possible with a script'],
            'loops that multiply'  => [$lists + $inner([
                'each' => 'a', 'content' => [['each' => 'b', 'content' => []]],
            ]), '', 'only a list of the entry'],
            'the same loop twice'  => [$lists + $inner([
                'each' => 'a', 'content' => [['each' => 'a', 'content' => []]],
            ]), '', 'only a list of the entry'],
            'the end of the tag'   => [[], 'a = "</SCRIPT>"', 'must not contain'],
            'an HTML comment'      => [[], '<!-- a', 'must not contain'],
            'reversed text'        => [[], "a = '\u{202E}'", 'cannot see'],
            'invisible letters'    => [['description' => "A\u{E0041}"], '', 'cannot see'],
            'invisible keys'       => [$template(["a\u{200B}" => 1]), '', 'cannot see'],
            'a very long template' => [['description' => str_repeat('a', 100_001)], '', 'larger'],
            'a very long script'   => [[], str_repeat('a', 50_001), 'larger'],
        ];
    }

    public function testWhatIsAllowedWorks(): void
    {
        $list    = self::list(['name' => self::text(), 'inner' => self::list(['deep' => self::text()])]);
        $element = $this->make(['settings' => ['a' => $list], 'template' => [
            'tag' => 'div', 'attributes' => ['data-custom-x' => '1', 'data-custom-x-tone' => 'a'], 'content' => [
                ['each' => 'a', 'content' => [['each' => 'inner', 'content' => [['text' => 'deep']]]]],
                ['tag' => 'input', 'attributes' => ['type' => 'text']],
            ],
        ]], '', 'const family = "👩‍👧";');
        self::assertSame(1, $element->definition->version);
    }

    /**
     * @dataProvider names
     */
    public function testNamesAreChecked(string $name): void
    {
        $this->expectException(InvalidDefinition::class);
        CustomElement::make($name, (object) self::design(), '', '');
    }

    /**
     * @return list<array{string}>
     */
    public static function names(): array
    {
        return [[''], ['Price'], ['a/b'], ['../a'], ['a--b'], ['a_b'], ['1a'], ["a\n"], [str_repeat('a', 61)]];
    }

    public function testTheVersionFollowsTheSettings(): void
    {
        $first = $this->make(['settings' => ['text' => self::text(), 'size' => self::choice('s', 'm')]]);

        // Texts, the template and CSS do not matter for saved pages.
        $same = $this->make(['title' => 'New', 'settings' => [
            'size' => ['title' => 'New'] + self::choice('m', 's'), 'text' => self::text(),
        ]], '.custom-x {}', '', $first);
        self::assertSame(1, $same->definition->version);

        $more = ['settings' => ['text' => self::text(), 'size' => self::choice('s', 'm', 'l'), 'new' => self::text()]];
        $next = $this->make($more, '', '', $first);
        self::assertSame(2, $next->definition->version);

        // A second change to the same draft is still the way from what is approved.
        self::assertSame(2, $this->make($more, '', '', $first)->definition->version);
        $third = $this->make(['settings' => ['words' => self::text(), 'size' => self::choice('s')]], '', '', $next, [
            (object) ['op' => 'rename', 'setting' => 'text', 'to' => 'words'],
            (object) ['op' => 'remove', 'setting' => 'new'],
            (object) ['op' => 'map', 'setting' => 'size', 'values' => (object) ['m' => 's', 'l' => 's']],
        ]);
        self::assertSame(3, $third->definition->version);
        self::assertSame(
            ['size' => 's', 'words' => 'Old'],
            $third->definition->migrate(['text' => 'Old', 'size' => 'm'], 1)
        );
        $third->checkFollows($first);

        // A saved page still works.
        $registry = Registry::builtIn();
        $registry->add($third->definition);
        $page = (new PageReader($registry))->read((string) json_encode(['schemaVersion' => 1, 'root' => [[
            'id' => 's', 'type' => 'section', 'version' => 1, 'props' => [], 'children' => [[
                'id' => 'x', 'type' => 'custom/x', 'version' => 1, 'props' => ['text' => 'Old', 'size' => 'm'],
                'children' => [],
            ]],
        ]]]));
        self::assertSame(['words' => 'Old', 'size' => 's'], $page->root[0]->children[0]->props);
    }

    /**
     * Done when: saved pages keep working. A change that would lose something is refused.
     *
     * @dataProvider losses
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param list<stdClass>       $steps
     */
    public function testChangesThatLoseSomethingAreRefused(
        array $before,
        array $after,
        array $steps,
        string $reason
    ): void {
        $approved = $this->make($before);
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageMatches("~$reason~");
        $this->make($after, '', '', $approved, $steps);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, list<stdClass>, string}>
     */
    public static function losses(): array
    {
        $settings = static fn (array $setting): array => ['settings' => ['a' => $setting]];
        $number   = static fn (int $min, int $max, array $more = []): array => $more + [
            'type' => 'integer', 'title' => 'A', 'description' => 'A.', 'min' => $min, 'max' => $max, 'default' => $min,
        ];
        $text     = self::text();
        $slot     = ['tag' => 'div', 'content' => [['slot' => 'children']]];
        $changed  = 'version 1 would lose this element';
        $map      = (object) ['op' => 'map', 'setting' => 'a', 'values' => (object) ['12' => 6]];

        return [
            'a removed setting'          => [$settings($text), ['settings' => []], [], "$changed.*does not exist"],
            'a shorter text'             => [$settings($text), $settings(['maxLength' => 5] + $text), [], $changed],
            'a missing choice'           => [$settings(self::choice('a', 'b')), $settings(self::choice('a')), [],
                $changed],
            'another type'               => [$settings($text), $settings($number(1, 5)), [], $changed],
            'a value per screen size'    => [$settings($number(1, 5)),
                $settings($number(1, 5, ['responsive' => true, 'default' => ['base' => 1]])), [], $changed],
            'numbers between the limits' => [$settings($number(1, 12)), $settings($number(1, 6)), [$map], $changed],
            'a shorter list'             => [$settings(self::list(['b' => $text])),
                $settings(['maxItems' => 2] + self::list(['b' => $text])), [], $changed],
            'a setting inside a list'    => [$settings(self::list(['b' => $text])),
                $settings(self::list(['c' => $text])), [], $changed],
            'what may be inside'         => [['children' => ['@content', 'custom/y'], 'template' => $slot],
                ['children' => ['custom/y'], 'template' => $slot], [], 'must still allow @content'],
            'the group'                  => [[], ['group' => 'layout'], [], 'group must stay content'],
        ];
    }

    /**
     * The website checks every change while the user waits.
     */
    public function testLargeElementsAreCheckedQuickly(): void
    {
        $settings = [];

        for ($i = 0; $i < 400; $i++) {
            $settings["a$i"] = ['type' => 'integer', 'title' => 'A', 'description' => 'A.', 'min' => 0, 'max' => 9999,
                'default' => 0];
        }

        $first = $this->make(['settings' => $settings]);
        $start = microtime(true);
        $this->make(['settings' => $settings + ['b' => self::text()]], '', '', $first);
        self::assertLessThan(5, microtime(true) - $start);
    }

    public function testAddOnsCannotUseTheReservedName(): void
    {
        $directory = sys_get_temp_dir() . '/sfpb-' . bin2hex(random_bytes(6));
        mkdir($directory);
        file_put_contents("$directory/a.json", (string) json_encode(self::design() + [
            'type' => 'custom/x', 'version' => 1, 'group' => 'content', 'children' => [],
        ]));

        try {
            $this->expectExceptionMessage('the vendor name custom is reserved');
            Registry::builtIn()->addDirectory($directory);
        } finally {
            unlink("$directory/a.json");
            rmdir($directory);
        }
    }

    public function testImportedVersionsMustFollow(): void
    {
        $first  = $this->make(['settings' => ['a' => self::text()]]);
        $second = $this->make(['settings' => ['a' => self::text(), 'b' => self::text()]], '', '', $first);
        $second->checkFollows($first);
        $reasons = [];

        foreach (
            [
                [$first, $second],
                [$this->make(['settings' => ['c' => self::text()]]), $first],
                [CustomElement::make('y', (object) self::design(), '', ''), $first],
            ] as [$new, $old]
        ) {
            try {
                $new->checkFollows($old);
            } catch (InvalidDefinition $e) {
                $reasons[] = $e->getMessage();
            }
        }

        self::assertCount(3, $reasons);
        self::assertStringContainsString('older than version 2', $reasons[0]);
        self::assertStringContainsString('the version is the same', $reasons[1]);
        self::assertStringContainsString('type must stay', $reasons[2]);
    }

    /**
     * @param array<string, mixed> $design
     * @param list<stdClass>       $steps
     */
    private function make(
        array $design = [],
        string $style = '',
        string $script = '',
        ?CustomElement $base = null,
        array $steps = []
    ): CustomElement {
        return CustomElement::make(
            'x',
            json_decode((string) json_encode((object) ($design + self::design()))),
            $style,
            $script,
            $base,
            $steps
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function design(): array
    {
        return ['title' => 'X', 'description' => 'For tests.', 'settings' => [], 'template' => ['tag' => 'div']];
    }

    /**
     * @return array<string, mixed>
     */
    private static function text(): array
    {
        return ['type' => 'text', 'title' => 'Text', 'description' => 'A text.', 'maxLength' => 50, 'default' => ''];
    }

    /**
     * @return array<string, mixed>
     */
    private static function choice(string ...$values): array
    {
        $options = array_map(static fn (string $value): array => ['value' => $value, 'title' => $value], $values);

        return ['type' => 'choice', 'title' => 'Choice', 'description' => 'A choice.',
            'default' => in_array('s', $values, true) ? 's' : $values[0], 'options' => $options];
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     */
    private static function list(array $settings): array
    {
        return ['type' => 'list', 'title' => 'List', 'description' => 'A list.', 'maxItems' => 5, 'default' => [],
            'item' => ['title' => 'Entry', 'settings' => $settings]];
    }
}
