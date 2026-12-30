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
use Sitefactory\SFPageBuilder\Elements\Problem;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Elements\Setting\ChoiceType;
use Sitefactory\SFPageBuilder\Elements\Styles;
use Sitefactory\SFPageBuilder\Renderer\PageRenderer;

final class StylesTest extends TestCase
{
    public function testTheListOfStylesIsComplete(): void
    {
        $styles = Styles::builtIn();

        foreach ($styles->all as $name => $style) {
            self::assertNotSame('', trim($style->description), $name);
            self::assertArrayHasKey($style->group, $styles->groups, $name);
            self::assertTrue($style->set === null || isset($styles->sets[$style->set]), $name);

            if ($style->type instanceof ChoiceType) {
                self::assertSame($style->type->values(), array_keys((array) $style->css), $name);
            } else {
                self::assertStringContainsString('{value}', (string) $style->css, $name);
            }

            foreach ($style->needs as $needed => $value) {
                self::assertSame([], $styles->all[$needed]->type->problems($value), "$name needs $needed");
            }
        }
    }

    /**
     * A page from before 0.10 has no styles, and stays as it was apart from its number.
     */
    public function testPagesInTheFirstFormatCanStillBeRead(): void
    {
        $missing = '{"id":"m","type":"gone/away","version":3,"props":{"a":{},"b":[]},"children":[]}';
        $rest    = '"root":[{"id":"s","type":"section","version":1,"props":{"container":"fluid"},"children":['
            . $missing . ']}]}';
        $reader  = new PageReader(Registry::builtIn());
        $page    = $reader->readStored('{"schemaVersion":1,' . $rest);

        self::assertSame('{"schemaVersion":2,' . $rest, $page->toJson());
        // The editor could still be open from before the update.
        self::assertSame('{"schemaVersion":2,' . $rest, $reader->read('{"schemaVersion":1,' . $rest, $page)->toJson());
    }

    public function testTheFirstFormatHasNoStyles(): void
    {
        $this->expectExceptionMessage('Only these keys are allowed: id, type, version, props, children');
        self::read(['paddingTop' => ['base' => 1]], format: 1);
    }

    public function testStylesAreStoredInOrderAndWithoutEmptyOnes(): void
    {
        $page = self::read([
            'textColor'  => ['md' => '#FFFFFF', 'base' => ''],
            'paddingTop' => ['lg' => 0, 'base' => 40],
            'fontSize'   => [],
        ]);

        self::assertSame(
            ['paddingTop' => ['base' => 40, 'lg' => 0], 'textColor' => ['md' => '#ffffff']],
            $page->root[0]->styles
        );
        self::assertStringNotContainsString('styles', self::read(['textColor' => ['base' => '']])->toJson());
    }

    /**
     * @dataProvider invalidStyles
     */
    public function testInvalidStylesAreRefused(mixed $styles, string $expected, string $type = 'section'): void
    {
        try {
            self::read($styles, $type);
        } catch (InvalidPage $e) {
            $found = array_map(static fn (Problem $problem): string => "$problem->path $problem->code", $e->problems);
            self::assertStringEndsWith($expected, $found[0]);

            return;
        }

        self::fail('It was accepted');
    }

    /**
     * @return array<string, array{mixed, string, 2?: string}>
     */
    public static function invalidStyles(): array
    {
        return [
            'a list'            => [[1], '/styles invalid_structure'],
            'unknown'           => [['zIndex' => ['base' => 1]], '/styles/zIndex unknown_setting'],
            'not for a row'     => [['paddingTop' => ['base' => 1]], '/styles/paddingTop unknown_setting', 'row'],
            'one value'         => [['paddingTop' => 40], '/styles/paddingTop invalid_value'],
            'unknown size'      => [['paddingTop' => ['tablet' => 40]], '/styles/paddingTop invalid_value'],
            'text as number'    => [['paddingTop' => ['base' => '40']], '/styles/paddingTop/base invalid_value'],
            'too much'          => [['paddingTop' => ['md' => 401]], '/styles/paddingTop/md invalid_value'],
            'CSS in a colour'   => [
                ['textColor' => ['base' => 'red;}</style><script>']], '/styles/textColor/base invalid_value',
            ],
            'CSS in a global'   => [['textColor' => ['base' => 'global:a)}']], '/styles/textColor/base invalid_value'],
            'colour as font'    => [['fontFamily' => ['base' => '#112233']], '/styles/fontFamily/base invalid_value'],
            'unknown option'    => [['shadow' => ['base' => 'huge']], '/styles/shadow/base invalid_value'],
        ];
    }

    public function testAnAddOnCanAllowFewerStylesLater(): void
    {
        $page = static fn (array $looks): Registry => self::withElement(['styles' => $looks]);
        $json = json_encode(['schemaVersion' => 2, 'root' => [[
            'id' => 's', 'type' => 'section', 'version' => 1, 'props' => [], 'children' => [[
                'id'     => 'x', 'type' => 'example/box', 'version' => 1, 'props' => [], 'children' => [],
                'styles' => ['paddingTop' => ['base' => 5], 'shadow' => ['base' => 'small']],
            ]],
        ]]]);

        $before = (new PageReader($page(['@spacing', 'shadow'])))->read($json)->root[0]->children[0];
        $after  = (new PageReader($page(['@spacing'])))->readStored($json)->root[0]->children[0];

        self::assertSame(['paddingTop', 'shadow'], array_keys($before->styles));
        self::assertSame(['paddingTop'], array_keys($after->styles));
        self::assertNull($after->unavailable);
    }

    /**
     * @dataProvider invalidDefinitions
     */
    public function testMistakesInDefinitionsAreFound(array $changes, string $expected): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage($expected);
        self::withElement($changes);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidDefinitions(): array
    {
        $two = ['tag' => 'span', 'styles' => true];

        return [
            'unknown style'   => [['styles' => ['zIndex']], 'styles: every entry must be'],
            'unknown group'   => [['styles' => ['@layout']], 'styles: every entry must be'],
            'not true'        => [['template' => ['tag' => 'div', 'styles' => ['x']]], 'can only be true'],
            'two tags'        => [['template' => ['tag' => 'div', 'content' => [$two, $two]]], 'only one tag'],
        ];
    }

    public function testValuesThatCameInAnotherWayCannotLeaveTheStyleTag(): void
    {
        $style = Styles::builtIn()->all['textColor'];

        self::assertSame('', $style->css('red}</style>'));
        self::assertSame('color:var(--sfpb-color-a-1)', $style->css('global:a-1'));
    }

    public function testColoursOfAddOnsCanBeGlobal(): void
    {
        $registry = self::withElement([
            'settings' => ['accent' => [
                'type' => 'color', 'title' => 'Accent', 'description' => 'Accent.', 'default' => '',
            ]],
            'template' => [
                'tag'        => 'div',
                'attributes' => ['data-accent' => ['setting' => 'accent']],
                'variables'  => ['--accent' => ['setting' => 'accent']],
            ],
        ]);
        $page = (new PageReader($registry))->read((string) json_encode(['schemaVersion' => 2, 'root' => [[
            'id' => 's', 'type' => 'section', 'version' => 1, 'props' => [], 'children' => [[
                'id'    => 'x', 'type' => 'example/box', 'version' => 1, 'children' => [],
                'props' => ['accent' => 'global:brand'],
            ]],
        ]]]));

        self::assertStringContainsString(
            '<div data-accent="var(--sfpb-color-brand)" style="--accent:var(--sfpb-color-brand);"></div>',
            (new PageRenderer($registry))->render($page)
        );
    }

    /**
     * @param array<string, mixed> $changes
     */
    private static function withElement(array $changes): Registry
    {
        $registry = Registry::builtIn();
        $registry->add(Definition::fromArray($changes + [
            'type'     => 'example/box', 'version' => 1, 'title' => 'Box', 'description' => 'A box.',
            'group'    => 'content', 'children' => [], 'settings' => [], 'template' => ['tag' => 'div'],
        ]));

        return $registry;
    }

    private static function read(mixed $styles, string $type = 'section', int $format = 2): Page
    {
        $node = ['id' => 'a', 'type' => $type, 'version' => 1, 'props' => [], 'styles' => $styles, 'children' => []];
        $root = $type === 'section' ? $node
            : ['id' => 's', 'type' => 'section', 'version' => 1, 'props' => [], 'children' => [$node]];

        return (new PageReader(Registry::builtIn()))->read(
            (string) json_encode(['schemaVersion' => $format, 'root' => [$root]])
        );
    }
}
