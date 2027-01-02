<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\Definition;
use Sitefactory\Bootcraft\Elements\InvalidDefinition;
use Sitefactory\Bootcraft\Elements\Registry;

final class DefinitionTest extends TestCase
{
    public function testTheBuiltInElementsAreComplete(): void
    {
        $all = Registry::builtIn()->all();

        self::assertEqualsCanonicalizing(
            [
                'section', 'row', 'column', 'heading', 'text', 'button', 'image', 'gallery', 'video', 'html', 'icon',
                'list', 'divider', 'spacer', 'quote', 'card', 'alert', 'badge', 'table', 'button-group',
                'accordion', 'accordion-item', 'tabs', 'tab', 'carousel', 'slide', 'modal', 'progress', 'counter',
                'field', 'menu', 'logo', 'search', 'languages', 'login',
            ],
            array_keys($all)
        );

        foreach ($all as $definition) {
            self::assertGreaterThan(20, strlen($definition->description), $definition->type);

            foreach ($definition->settings as $name => $setting) {
                self::assertGreaterThan(20, strlen($setting->description), "$definition->type: $name");
            }

            foreach ($definition->children as $child) {
                self::assertTrue($child === '@content' || isset($all[$child]), "$definition->type: $child");
            }
        }
    }

    /**
     * Each case changes one thing in the valid example definition.
     *
     * @dataProvider mistakes
     *
     * @param array<int|string> $path
     */
    public function testMistakesInADefinitionAreRefused(array $path, mixed $value, string $message): void
    {
        $data   = self::example();
        $target = &$data;

        foreach ($path as $key) {
            $target = &$target[$key];
        }

        $target = $value;

        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage($message);
        Definition::fromArray($data);
    }

    /**
     * @return array<string, array{array<int|string>, mixed, string}>
     */
    public static function mistakes(): array
    {
        $content = ['template', 'content', 0];
        $class   = ['template', 'classes', 1];

        return [
            'unknown key'              => [['php'], 'phpinfo();', 'unknown keys: php'],
            'type with capitals'       => [['type'], 'Example/Notice', 'type is not valid'],
            'type is a path'           => [['type'], '../notice', 'type is not valid'],
            'no description'           => [['description'], ' ', 'description must be a text'],
            'setting: no description'  => [['settings', 'tone', 'description'], '', '"description" must be a text'],
            'setting: unknown type'    => [['settings', 'tone', 'type'], 'php', '"type" must be'],
            'setting: bad name'        => [['settings', 'on-click'], ['type' => 'boolean'], 'camelCase'],
            'setting: bad default'     => [['settings', 'tone', 'default'], 'green', '"default" must be one of'],
            'setting: bad control'     => [['settings', 'tone', 'control'], 'slider', '"control" must be one of'],
            'option with markup'       => [['settings', 'tone', 'options', 0, 'value'], 'a"b', 'option value'],
            'migration missing'        => [['version'], 4, 'migrations must hold one entry'],
            'migration: unknown step'  => [['migrations', 0, 'steps', 0, 'op'], 'eval', '"op" must be one of'],
            'template: script tag'     => [['template', 'tag'], 'script', 'tag must be one of'],
            'template: iframe tag'     => [[...$content, 'tag'], 'iframe', 'tag must be one of'],
            'template: event handler'  => [['template', 'attributes', 'onclick'], 'alert(1)', 'the name onclick'],
            'template: style'          => [['template', 'attributes', 'style'], 'color:red', 'the name style'],
            'template: href'           => [['template', 'attributes', 'href'], 'javascript:x', 'the name href'],
            'template: literal text'   => [$content, 'Hello', 'must be an object'],
            'template: unknown node'   => [$content, ['html' => '<b>'], 'must have one of'],
            'template: no setting'     => [[...$content, 'content', 0, 'text'], 'nope', 'name of a setting'],
            'template: wrong type'     => [[...$content, 'content', 0, 'text'], 'divider', 'type that cannot be used'],
            'template: a without link' => [[...$content, 'tag'], 'a', '"link" is needed'],
            'template: no slot'        => [['template', 'content', 2, 'content'], [], 'exactly one'],
            'template: slot in strong' => [['template', 'content', 2, 'tag'], 'strong', 'directly inside one of'],
            'template: content in hr'  => [
                ['template', 'content', 1, 'content'], [['text' => 'title']], 'cannot have content',
            ],
            'template: text in class'  => [$class, ['setting' => 'title', 'class' => '{value}'], 'type that cannot'],
            'template: two classes'    => [['template', 'classes', 0], 'a b', 'is not valid'],
            'template: no infix'       => [['template', 'classes', 2, 'class'], 'p-{value}', 'must use {infix}'],
            'template: map with a gap' => [
                ['template', 'attributes', 'role', 'map'], ['danger' => 'alert'], 'must cover every value',
            ],
            'template: row in a div'   => [$content, ['tag' => 'tr'], 'tr must be directly inside thead or tbody'],
            'template: div in a table' => [
                $content, ['tag' => 'table', 'content' => [['tag' => 'div']]], 'table can only contain',
            ],
            'template: text in a row'  => [
                $content,
                ['tag' => 'table', 'content' => [['tag' => 'tbody', 'content' => [
                    ['tag' => 'tr', 'content' => [['text' => 'title']]],
                ]]]],
                'tr can only contain',
            ],
            'template: bad scope'      => [
                $content,
                ['tag' => 'table', 'content' => [['tag' => 'tbody', 'content' => [
                    ['tag' => 'tr', 'content' => [['tag' => 'th', 'attributes' => ['scope' => 'all']]]],
                ]]]],
                'must be "col" or "row"',
            ],
            'template: position alone' => [[...$content, 'if'], ['position' => 'first'], 'only possible in a loop'],
            'template: no icon'        => [$content, ['icon' => 'title'], 'type that cannot be used'],
            'label: only a text'       => [['label'], ['text' => 'title'], 'label must be one tag'],
            'label: with the children' => [
                ['label'], ['tag' => 'div', 'content' => [['slot' => 'children']]], 'not in a loop or a label',
            ],
            'template: current alone'  => [[...$content, 'if'], ['current' => true], 'in an element with a label'],
            'template: place alone'    => [
                ['template', 'attributes', 'data-bs-slide-to'], ['place' => true], 'needs: setting',
            ],
            'template: labels twice'   => [
                ['template', 'content', 2, 'content'],
                [['slot' => 'children'], ['slot' => 'labels'], ['tag' => 'ul', 'content' => [['slot' => 'labels']]]],
                'the labels can only be shown once',
            ],
            'template: labels in p'    => [
                $content, ['tag' => 'p', 'content' => [['slot' => 'labels']]], 'directly inside one of',
            ],
            'template: no such target' => [
                ['template', 'attributes', 'data-bs-target'], ['target' => 'panel'], 'no tag in the same loop',
            ],
            'template: bad target'     => [
                ['template', 'attributes', 'data-bs-target'], ['target' => 'a b', 'of' => 'parent'], 'is not valid',
            ],
            'template: bad relation'   => [
                ['template', 'attributes', 'data-bs-target'], ['target' => 'a', 'of' => 'page'], 'can only be "parent"',
            ],
            'template: tabindex'       => [['template', 'attributes', 'tabindex'], '3', 'must be "0" or "-1"'],
            'assets: bootstrap'        => [['assets'], ['bootstrap' => ['../x']], 'must be one of: alert'],
            'setting: no table'        => [
                ['settings', 'tone'],
                [
                    'type' => 'list', 'control' => 'table', 'title' => 'A', 'description' => 'B', 'maxItems' => 3,
                    'default' => [], 'item' => ['title' => 'C', 'settings' => [
                        'a' => [
                            'type' => 'text', 'title' => 'A', 'description' => 'B', 'maxLength' => 9, 'default' => '',
                        ],
                    ]],
                ],
                'needs a list of rows',
            ],
            'template: bad condition'  => [
                [...$content, 'if'], ['setting' => 'tone', 'is' => 'green'], 'not a possible value',
            ],
        ];
    }

    public function testTheExampleItselfIsValid(): void
    {
        self::assertSame('example/notice', Definition::fromArray(self::example())->type);
    }

    public function testAnElementNamesTheScriptsOfBootstrapThatItNeeds(): void
    {
        $all = Registry::builtIn()->all();

        foreach ($all as $definition) {
            $html = json_encode([$definition->template, $definition->label], JSON_UNESCAPED_SLASHES);
            preg_match_all('/"data-bs-(toggle|slide)":"(\w+)"/', (string) $html, $matches, PREG_SET_ORDER);

            $needed = array_map(
                static fn (array $match): string => $match[1] === 'slide' ? 'carousel' : $match[2],
                $matches
            );
            // A part such as a tab never stands alone, so the element around it can ask for the script.
            $around = array_filter($all, static fn (Definition $one): bool
                => in_array($definition->type, $one->children, true));
            $named  = array_merge(...array_map(
                static fn (Definition $one): array => $one->bootstrap,
                array_values([$definition, ...array_values($around)])
            ));

            self::assertSame([], array_diff($needed, $named), $definition->type);
        }
    }

    public function testAddOnsCannotReplaceExistingElements(): void
    {
        $registry = Registry::builtIn();
        $registry->addDirectory(dirname(__DIR__) . '/fixtures/addon');
        self::assertNotNull($registry->get('example/notice'));

        try {
            $registry->addDirectory(dirname(__DIR__) . '/fixtures/addon');
            self::fail('The same type was added twice');
        } catch (InvalidDefinition $e) {
            self::assertStringContainsString('exists already', $e->getMessage());
        }

        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage('needs a vendor name');
        $registry->add(Definition::fromArray(['type' => 'accordion'] + self::example()));
    }

    public function testAMissingAddOnFolderIsReported(): void
    {
        $this->expectException(InvalidDefinition::class);
        Registry::builtIn()->addDirectory(__DIR__ . '/missing');
    }

    /**
     * @return array<string, mixed>
     */
    private static function example(): array
    {
        $json = (string) file_get_contents(dirname(__DIR__) . '/fixtures/addon/notice.json');

        return json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    }
}
