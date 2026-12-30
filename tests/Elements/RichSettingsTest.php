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
use Sitefactory\SFPageBuilder\Elements\EditorSchema;
use Sitefactory\SFPageBuilder\Elements\InvalidDefinition;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Problem;
use Sitefactory\SFPageBuilder\Elements\Registry;

/**
 * Lists, colours, groups, conditions, ids, variables and files, with the example "steps" from an add-on.
 */
final class RichSettingsTest extends TestCase
{
    private const PHASES = ['settings', 'phases', 'item', 'settings'];

    /** The section inside the loop over the phases. */
    private const PHASE = ['template', 'content', 2, 'content', 0];

    /** The line inside the loop over the steps. */
    private const STEP = [...self::PHASE, 'content', 1, 'content', 0];

    /**
     * Each case changes one thing in the valid example.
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
        $accent = ['settings', 'accent'];
        $button = ['template', 'content', 3];
        $input  = [...self::STEP, 'content', 0];
        $list   = ['type' => 'list', 'title' => 'L', 'description' => 'L', 'maxItems' => 1, 'default' => []];
        $text   = ['type' => 'text', 'title' => 'T', 'description' => 'T', 'maxLength' => 9, 'default' => ''];
        $nested = $list + ['item' => ['title' => 'I', 'settings' => ['b' => $list + [
            'item' => ['title' => 'I', 'settings' => ['c' => $text]],
        ]]]];

        return [
            'colour with a name'        => [[...$accent, 'default'], 'red', 'must be a colour with six digits'],
            'colour that ends a value'  => [[...$accent, 'default'], '#000000;x:y', 'must be a colour'],
            'list: no entries'          => [['settings', 'phases', 'item', 'settings'], [], 'must not be empty'],
            'list: too many entries'    => [['settings', 'phases', 'maxItems'], 501, '"maxItems" must be from 1'],
            'list: bad default'         => [['settings', 'phases', 'default'], [['x' => 1]], 'unknown setting'],
            'list: bad example'         => [
                ['settings', 'phases', 'example'], [['steps' => [['done' => 'yes']]]],
                '"example"/0/steps/0/done – Steps – Done must be true or false',
            ],
            'list: responsive'          => [['settings', 'phases', 'responsive'], true, 'a list cannot be responsive'],
            'list: too deep'            => [
                [...self::PHASES, 'steps', 'item', 'settings', 'a'], $nested, 'only 3 lists',
            ],
            'group: unknown'            => [[...$accent, 'group'], 'other', '"group" must be one of'],
            'group: empty'              => [['groups', 'more'], ['title' => 'More'], 'a group without settings'],
            'group: inside a list'      => [[...self::PHASES, 'title', 'group'], 'design', 'unknown keys: group'],
            'if: unknown setting'       => [[...$accent, 'if'], ['setting' => 'nope'], 'name of a setting'],
            'if: itself'                => [[...$accent, 'if'], ['setting' => 'accent'], 'name of a setting'],
            'if: outside the list'      => [
                [...self::PHASES, 'title', 'if'], ['setting' => 'accent'], 'name of a setting',
            ],
            'if: impossible value'      => [
                [...$accent, 'if'], ['setting' => 'gap', 'is' => 99], 'not a possible value',
            ],
            'if: one of several'        => [
                [...$accent, 'if'], [['setting' => 'title'], ['setting' => 'nope']], 'accent/if/1/setting must be',
            ],
            'file: path'                => [['assets', 'scripts', 0], '../steps.js', 'every file name is not valid'],
            'file: address'             => [['assets', 'scripts', 0], 'https://x.y/a.js', 'every file name'],
            'file: wrong kind'          => [['assets', 'styles', 0], 'steps.js', 'every file name is not valid'],
            'each: not a list'          => [['template', 'content', 2, 'each'], 'accent', 'type that cannot be used'],
            'each: other settings'      => [
                ['template', 'content', 0, 'content', 0, 'text'], 'label', 'name of a setting',
            ],
            'id: used twice'            => [[...self::PHASE, 'attributes', 'id'], ['id' => 'tick'], 'has the id tick'],
            'id: missing'               => [
                [...self::PHASE, 'attributes', 'aria-labelledby'], ['id' => 'nope'], 'no tag in the same loop',
            ],
            'id: in another loop'       => [
                [...self::PHASE, 'attributes', 'aria-labelledby'], ['id' => 'tick'], 'no tag in the same loop',
            ],
            'id: fixed text'            => [[...$button, 'attributes', 'id'], 'top', 'must be an object'],
            'id: with a hyphen'         => [[...$button, 'attributes', 'id'], ['id' => 'a-b'], 'is not valid'],
            'for: fixed text'           => [
                [...self::STEP, 'content', 1, 'attributes', 'for'], 'top', 'must be {"id"',
            ],
            'variable: text'            => [
                ['template', 'variables', '--x'], ['setting' => 'title'], 'type that cannot be used',
            ],
            'variable: not a variable'  => [
                ['template', 'variables', 'color'], ['setting' => 'accent'], 'the name color',
            ],
            'variable: unknown unit'    => [
                ['template', 'variables', '--x'], ['setting' => 'gap', 'unit' => 'px;x'], 'unit must be one of',
            ],
            'variable: colour and unit' => [
                ['template', 'variables', '--x'], ['setting' => 'accent', 'unit' => 'px'], 'type that cannot be used',
            ],
            'input: password'           => [[...$input, 'attributes', 'type'], 'password', 'input needs the attribute'],
            'input: no type'            => [[...$input, 'attributes'], [], 'input needs the attribute'],
            'input: name'               => [[...$input, 'attributes', 'name'], 'card', 'the name name'],
            'input: fills in data'      => [
                [...$input, 'attributes', 'autocomplete'], 'cc-number', 'can only be "off"',
            ],
            'button in a button'        => [
                [...$button, 'content', 0], ['tag' => 'button'], 'inside a link or a button',
            ],
            'button: form action'       => [[...$button, 'attributes', 'formaction'], '/x', 'the name formaction'],
            'hidden: text'              => [[...$button, 'attributes', 'disabled'], 'no', 'must be an object'],
            'open on a button'          => [[...$button, 'attributes', 'open'], true, 'not possible on this tag'],
            'attribute of the editor'   => [[...$button, 'attributes', 'data-gjs-type'], 'x', 'the name data-gjs-type'],
            'placeholder on a button'   => [[...$button, 'attributes', 'placeholder'], 'x', 'the name placeholder'],
        ];
    }

    public function testListsAreCompletedAndChecked(): void
    {
        $page = $this->reader()->read(self::page([
            'accent' => '#ABCDEF',
            'phases' => [['steps' => [['label' => 'A', 'help' => '<b><p>Text</p></b>']]], ['title' => 'B']],
        ]));

        self::assertSame(
            [
                [
                    'title' => 'Phase',
                    'tint'  => '',
                    'steps' => [
                        [
                            'label'  => 'A', 'hasHelp' => false, 'help' => '<p>Text</p>', 'done' => false,
                            'anchor' => '',
                        ],
                    ],
                ],
                ['title' => 'B', 'tint' => '', 'steps' => []],
            ],
            self::props($page)['phases']
        );
        self::assertSame('#abcdef', self::props($page)['accent']);
        self::assertSame(['example/steps', 'section'], $page->types());

        $steps = [['label' => "a\nb", 'x' => 1], 'text', ['help' => '<p onclick="x">a</p>']];
        $paths = [
            '/0', '/0/label', '/1', '/2/help',
        ];
        self::assertSame(
            array_map(
                static fn (string $path): string => "/root/0/children/0/props/phases/1/steps$path invalid_value",
                $paths
            ),
            $this->problems(self::page(['phases' => [[], ['steps' => $steps]]]))
        );

        foreach ([['a' => 1], 'text', null, array_fill(0, 6, [])] as $value) {
            self::assertSame(
                ['/root/0/children/0/props/phases invalid_value'],
                $this->problems(self::page(['phases' => $value]))
            );
        }
    }

    public function testTheSiteFilterReachesTextsInLists(): void
    {
        $filter = static fn (string $text): string => strip_tags($text, '<p>');
        $steps  = static fn (string ...$texts): array => ['phases' => [['steps' => array_map(
            static fn (string $text): array => ['help' => $text],
            $texts
        )]]];
        $before = $this->reader()->read(self::page($steps('<p><b>One</b></p>', '<p><b>Two</b></p>')));
        $after  = $this->reader()->read(
            self::page($steps('<p><b>New</b></p>', '<p><b>Two</b></p>', '<p><b>One</b></p>')),
            $before,
            $filter
        );

        // Moving an entry does not change its text, so what others wrote stays.
        self::assertSame(
            ['<p>New</p>', '<p><b>Two</b></p>', '<p><b>One</b></p>'],
            array_column(self::props($after)['phases'][0]['steps'], 'help')
        );
    }

    public function testMigrationsReachIntoLists(): void
    {
        $data               = self::example();
        $data['version']    = 2;
        $data['migrations'] = [['from' => 1, 'steps' => [
            ['op' => 'each', 'setting' => 'phases', 'steps' => [
                ['op' => 'rename', 'setting' => 'name', 'to' => 'title'],
                ['op' => 'each', 'setting' => 'steps', 'steps' => [
                    ['op' => 'map', 'setting' => 'done', 'values' => ['yes' => true, 'no' => false]],
                ]],
            ]],
        ]]];
        $registry = Registry::builtIn();
        $registry->add(Definition::fromArray($data));
        $page   = (new PageReader($registry))->read(self::page([
            'phases' => [['name' => 'Old', 'steps' => [['label' => 'A', 'done' => 'yes'], ['label' => 'B']]]],
        ]));
        $phases = self::props($page)['phases'];

        self::assertSame('Old', $phases[0]['title']);
        self::assertSame([true, false], array_column($phases[0]['steps'], 'done'));

        $data['migrations'][0]['steps'][0]['steps'][0]['op'] = 'eval';
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage('migrations/0/steps/0/steps/0: "op" must be one of');
        Definition::fromArray($data);
    }

    public function testTheEditorGetsGroupsListsAndConditions(): void
    {
        $keys     = [];
        $registry = Registry::builtIn();
        $registry->add(Definition::fromArray(self::example()));
        $schema = (new EditorSchema($registry, static function (string $key, string $text) use (&$keys): string {
            $keys[] = $key;

            return $text;
        }))->toArray();
        $steps    = array_column($schema['elements'], null, 'type')['example/steps'];
        $settings = array_column($steps['settings'], null, 'name');

        self::assertSame(
            [['name' => 'content', 'title' => 'Content'], ['name' => 'design', 'title' => 'Design']],
            $steps['groups']
        );
        self::assertSame(['setting' => 'accent'], $settings['gap']['if']);
        self::assertSame('design', $settings['gap']['group']);
        self::assertArrayNotHasKey('group', $settings['title']);
        self::assertSame('Phase', $settings['phases']['item']['title']);
        self::assertSame(
            'Label',
            $settings['phases']['item']['settings'][2]['item']['settings'][0]['title']
        );
        self::assertContains('example/steps.groups.design.title', $keys);
        self::assertContains('example/steps.settings.phases.item.settings.steps.item.title', $keys);
    }

    public function testAFaultyDefinitionDoesNotStopTheOthers(): void
    {
        $directory = sys_get_temp_dir() . '/sfpb-' . bin2hex(random_bytes(5));
        mkdir($directory);
        file_put_contents("$directory/a.json", '{"type": "example/broken"}');
        file_put_contents("$directory/b.json", json_encode(self::example()));
        file_put_contents("$directory/c.json", '{');
        $messages = [];
        $registry = Registry::builtIn();
        $registry->addDirectory($directory, static function (InvalidDefinition $e) use (&$messages): void {
            $messages[] = $e->getMessage();
        });
        array_map('unlink', glob("$directory/*") ?: []);
        rmdir($directory);

        self::assertNotNull($registry->get('example/steps'));
        self::assertCount(2, $messages);
        self::assertStringStartsWith('a.json: the definition needs: version', $messages[0]);
        self::assertStringStartsWith('c.json: Syntax error', $messages[1]);
    }

    /**
     * @dataProvider incompatibleChanges
     */
    public function testAnAddOnThatHasChangedDoesNotBreakThePage(callable $change, string $reason): void
    {
        $inside = ['id' => 'h', 'type' => 'heading', 'version' => 1, 'props' => ['text' => 'Hi'], 'children' => []];
        $before = ['children' => ['heading'], 'template' => ['tag' => 'div', 'content' => [['slot' => 'children']]]];
        $reader = static function (array $definition): PageReader {
            $registry = Registry::builtIn();
            $registry->add(Definition::fromArray($definition));

            return new PageReader($registry);
        };
        $data = json_decode(self::page(['title' => 'Old', 'phases' => [['title' => 'A']]]), true);
        $data['root'][0]['children'][0]['children'] = [$inside];
        $data['root'][0]['children'][]              = ['id' => 'h2'] + $inside;
        $saved = $reader($before + self::example())->read((string) json_encode($data))->toJson();

        $now  = $reader($change($before + self::example()));
        $page = $now->readStored($saved);

        self::assertSame(['example/steps'], $page->unavailableTypes());
        self::assertStringContainsString($reason, (string) $page->unavailable()[0]->reason);
        self::assertSame(['heading', 'section'], $page->types());
        self::assertSame($saved, $page->toJson());

        // Everything else can still be changed, and the element comes back with a correct add-on.
        $other = str_replace('"text":"Hi","level":2,"align":{"base":"start"}},"children":[]}]}]', '"text":"Bye"}'
            . ',"children":[]}]}]', $saved);
        $after = $now->read($other, $page)->toJson();
        self::assertStringContainsString('Bye', $after);
        self::assertSame([], $reader($before + self::example())->readStored($after)->unavailableTypes());

        // Nobody can bring in such an element from outside.
        $this->expectException(InvalidPage::class);
        $now->read($saved);
    }

    /**
     * @return array<string, array{callable, string}>
     */
    public static function incompatibleChanges(): array
    {
        $without = static function (string $name): callable {
            return static function (array $data) use ($name): array {
                unset($data['settings'][$name]);

                return $data;
            };
        };

        return [
            'a setting is gone'     => [$without('title'), '/props/title: example/steps has no such setting'],
            'a limit is lower'      => [static function (array $data): array {
                $data['settings']['title']['maxLength'] = 2;

                return $data;
            }, '/props/title: Title must not be longer'],
            'children are gone'     => [
                static fn (array $data): array => ['children' => [], 'template' => ['tag' => 'div']] + $data,
                'example/steps cannot contain heading',
            ],
            'it belongs elsewhere'  => [
                static fn (array $data): array => ['group' => 'layout'] + $data,
                'section cannot contain example/steps',
            ],
        ];
    }

    private function reader(): PageReader
    {
        $registry = Registry::builtIn();
        $registry->add(Definition::fromArray(self::example()));

        return new PageReader($registry);
    }

    /**
     * @return string[]
     */
    private function problems(string $json): array
    {
        try {
            $this->reader()->read($json);
        } catch (InvalidPage $e) {
            return array_map(static fn (Problem $problem): string => "$problem->path $problem->code", $e->problems);
        }

        return [];
    }

    /**
     * @param array<string, mixed> $props
     */
    private static function page(array $props): string
    {
        return (string) json_encode(['schemaVersion' => 1, 'root' => [[
            'id' => 's', 'type' => 'section', 'version' => 1, 'props' => [], 'children' => [
                ['id' => 'a', 'type' => 'example/steps', 'version' => 1, 'props' => $props, 'children' => []],
            ],
        ]]]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function props(Page $page): array
    {
        return $page->root[0]->children[0]->props;
    }

    /**
     * @return array<string, mixed>
     */
    private static function example(): array
    {
        $json = (string) file_get_contents(dirname(__DIR__) . '/fixtures/addon/steps.json');

        return json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    }
}
