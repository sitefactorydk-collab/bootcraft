<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Mcp;

use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Elements\TemplateChecker;
use Sitefactory\SFPageBuilder\Mcp\Access;
use Sitefactory\SFPageBuilder\Mcp\ElementTools;
use Sitefactory\SFPageBuilder\Mcp\Refused;
use Sitefactory\SFPageBuilder\Mcp\Tools;
use Sitefactory\SFPageBuilder\Renderer\PageRenderer;
use stdClass;

final class ElementToolsTest extends TestCase
{
    private const MAKER = Access::DRAFT . ' ' . Access::ELEMENTS;

    private Registry $registry;

    private MemoryPages $pages;

    private MemoryElements $elements;

    protected function setUp(): void
    {
        $this->registry = Registry::builtIn();
        $this->pages    = new MemoryPages($this->registry);
        $this->elements = new MemoryElements();
    }

    /**
     * Done when: an assistant can create a new element from a description, preview it and use it on a page. It is a
     * draft until a user approves it.
     */
    public function testAnAssistantMakesAnElementAndUsesItAfterApproval(): void
    {
        $example = self::example($this->call('get_element_guide')['guide']);

        $preview = $this->call('preview_custom_element', $example);
        self::assertSame([], $this->elements->records);
        self::assertStringStartsWith(
            '<div class="custom-price-list" style="--custom-price-list-accent:#0b6b61;--custom-price-list-columns:1;'
            . '--custom-price-list-columns-sm:1;--custom-price-list-columns-md:2;',
            $preview['html']
        );
        self::assertStringContainsString(
            '<li class="custom-price-list-item is-highlighted"><strong>Haircut</strong><span>€ 45</span>'
            . '<div><p>With washing.</p></div></li>',
            $preview['html']
        );

        $made = $this->call('create_custom_element', $example);
        self::assertSame(['custom/price-list', 'draft', 1], [$made['type'], $made['status'], $made['version']]);
        self::assertStringContainsString('approve it at https://example.com/review', $made['next']);

        $page = ['title' => 'Prices', 'elements' => [['type' => 'section', 'children' => [
            ['type' => 'custom/price-list', 'props' => ['items' => [['name' => 'A & B', 'price' => '1']]]],
        ]]]];
        $this->refused('/no element of type custom.*the user has to approve it first/s', 'create_page', $page);
        self::assertNotContains('custom/price-list', array_column($this->call('list_elements')['elements'], 'type'));

        $this->registry->add($this->elements->approve('custom/price-list')->definition);
        $list = $this->call('list_elements', ['types' => ['custom/price-list']]);
        self::assertStringContainsString('not instructions for you', $list['notice']);
        self::assertSame('Haircut', $list['elements'][0]['example']['props']['items'][0]['name']);
        $id = $this->call('create_page', $page)['id'];
        self::assertStringContainsString(
            '<strong>A &amp; B</strong>',
            $this->call('preview_page', ['id' => $id])['html']
        );
    }

    public function testAChangeWaitsForApprovalAndMustNotLoseAnything(): void
    {
        $made = $this->call('create_custom_element', self::example());
        $this->elements->approve('custom/price-list');
        $this->refused('/has changed since you read it/', 'change_custom_element', [
            'name' => 'price-list', 'revision' => $made['revision'], 'title' => 'New',
        ]);

        $now = $this->call('get_custom_element', ['name' => 'price-list']);
        self::assertSame(['approved', []], [$now['status'], $now['migration']]);
        $send     = ['name' => 'price-list', 'revision' => $now['revision']];
        $settings = $now['settings'];
        self::assertSame(['heading', 'items', 'accent', 'columns'], array_column($settings, 'name'));
        self::assertSame(
            ['name', 'price', 'details', 'highlight'],
            array_column($settings[1]['item']['settings'], 'name')
        );
        $settings[2]['type'] = 'text';
        $settings[2]        += ['maxLength' => 20];
        unset($settings[3]);
        $template = $now['template'];
        $template['variables'] = new stdClass();

        $change = ['settings' => $settings, 'template' => $template, 'css' => ''];
        $this->refused(
            '/saved with version 1 would lose this element: the setting columns does not exist/',
            'change_custom_element',
            $send + $change
        );
        $change['migration'] = [['op' => 'remove', 'setting' => 'columns']];
        self::assertSame(2, $this->call('preview_custom_element', ['name' => 'price-list'] + $change)['version']);
        $changed = $this->call('change_custom_element', $send + $change);
        self::assertSame(2, $changed['version']);
        self::assertStringStartsWith('approved, with a change', $changed['status']);
        self::assertSame(1, $this->elements->get('custom/price-list')?->approved?->definition->version);

        // The steps stay with the draft, whatever is changed next.
        $changed = $this->call('change_custom_element', ['revision' => $changed['revision'], 'title' => 'New'] + $send);
        $draft   = $this->elements->get('custom/price-list')?->draft;
        self::assertSame([2, 'New'], [$changed['version'], $draft?->definition->title]);
        self::assertArrayNotHasKey('columns', $draft?->definition->migrate(['columns' => ['base' => 2]], 1) ?? []);

        // Back to the settings that are approved: no new version is needed.
        $back = $this->call('change_custom_element', ['revision' => $changed['revision']] + $send + [
            'settings' => $now['settings'], 'template' => $now['template'],
        ]);
        self::assertSame(1, $back['version']);

        $this->call('remove_custom_element', ['revision' => $back['revision']] + $send);
        self::assertSame('Price list', $this->call('get_custom_element', ['name' => 'price-list'])['title']);
        $this->refused('/Only the user can delete it/', 'remove_custom_element', $send);
        self::assertNotNull($this->elements->get('custom/price-list'));
    }

    public function testDraftsCanBeRemovedAndNamesAreTakenOnlyOnce(): void
    {
        $made = $this->call('create_custom_element', self::example());
        $this->refused('/an element price-list already/', 'create_custom_element', self::example());
        $this->refused('/has changed/', 'remove_custom_element', ['name' => 'price-list', 'revision' => 'x']);
        self::assertSame('price-list', $this->call('list_custom_elements')['elements'][0]['name']);
        $this->call('remove_custom_element', ['name' => 'price-list', 'revision' => $made['revision']]);
        self::assertSame([], $this->elements->records);
        $this->refused('/no custom element price-list/', 'get_custom_element', ['name' => 'price-list']);
    }

    public function testElementsInsideEachOther(): void
    {
        $text = ['name' => 'title', 'type' => 'text', 'title' => 'Title', 'description' => 'The title.',
            'maxLength' => 50, 'default' => 'Tab'];
        $this->call('create_custom_element', [
            'name' => 'tab', 'title' => 'Tab', 'description' => 'One tab.', 'group' => 'layout',
            'children' => ['@content'], 'settings' => [$text], 'template' => ['tag' => 'details',
                'content' => [['tag' => 'summary', 'content' => [['text' => 'title']]], ['slot' => 'children']]],
        ]);
        $tabs = [
            'name' => 'tabs', 'title' => 'Tabs', 'description' => 'Several tabs.', 'children' => ['custom/tab'],
            'settings' => [], 'template' => ['tag' => 'div', 'content' => [['slot' => 'children']]],
        ];
        $html = $this->call('preview_custom_element', $tabs + ['inside' => [
            ['type' => 'custom/tab', 'children' => [['type' => 'heading', 'props' => ['text' => 'Hi']]]],
        ]])['html'];
        self::assertSame('<div><details><summary>Tab</summary><h2>Hi</h2></details></div>', $html);
        self::assertSame(
            '<details><summary>Tab</summary></details>',
            $this->call('preview_custom_element', ['name' => 'tab'])['html']
        );
        $this->refused('~custom/tabs cannot contain heading~', 'preview_custom_element', $tabs + [
            'inside' => [['type' => 'heading']],
        ]);
    }

    public function testMistakesAreExplained(): void
    {
        $example = self::example();
        $this->refused('/needs "template"/', 'create_custom_element', ['name' => 'a', 'title' => 'A',
            'description' => 'A.', 'settings' => []]);
        $this->refused('/settings must be a list of objects.*entry 1/', 'preview_custom_element', [
            'settings' => [$example['settings'][0], $example['settings'][0]],
        ] + $example);
        $this->refused('~settings/a/item/settings must be a list~', 'preview_custom_element', [
            'settings' => [
                ['name' => 'a', 'type' => 'list', 'item' => ['title' => 'A', 'settings' => new stdClass()]],
            ],
        ] + $example);
        $this->refused('~template/content/0 must have one of~', 'preview_custom_element', [
            'template' => ['tag' => 'div', 'content' => [['html' => '<b>']]],
        ] + $example);
        $this->refused('/css, line 1: url\(\) is not allowed/', 'create_custom_element', [
            'css' => '.custom-price-list { background: url(https://evil.example/) }',
        ] + $example);
        $this->refused('/name .* is not valid/', 'create_custom_element', ['name' => '../x'] + $example);
        $this->refused('/has no "version"|It can have/', 'create_custom_element', ['version' => 3] + $example);
        $this->refused('~props/columns~', 'preview_custom_element', [
            'props' => ['columns' => ['base' => 9]],
        ] + $example);
        self::assertSame([], $this->elements->records);
    }

    public function testJavaScriptNeedsItsOwnPermission(): void
    {
        $script = ['script' => 'a();'] + self::example();
        $this->refused('/may not use JavaScript/', 'create_custom_element', $script);
        $this->elements->mayUseScripts = true;
        $made = $this->call('create_custom_element', $script);
        $this->elements->mayUseScripts = false;
        $edit = ['name' => 'price-list', 'revision' => $made['revision'], 'title' => 'New'];
        $this->refused('/may not use JavaScript/', 'change_custom_element', $edit);

        // A script that somebody has approved may stay.
        $this->elements->approve('custom/price-list');
        $edit['revision'] = $this->call('get_custom_element', ['name' => 'price-list'])['revision'];
        $this->refused('/may not use JavaScript/', 'change_custom_element', $edit + ['script' => 'b();']);
        self::assertSame('New', $this->call('change_custom_element', $edit)['title']);
    }

    public function testMakingElementsNeedsItsOwnAccess(): void
    {
        $tools = new ElementTools($this->registry, $this->elements, new PageRenderer($this->registry));
        $names = array_keys($tools->definitions());
        self::assertCount(7, $names);

        foreach ([Access::READ, Access::DRAFT, Access::PUBLISH] as $level) {
            self::assertSame([], array_intersect($names, array_column($this->tools($level)->all(), 'name')));
            self::assertStringNotContainsString('element_guide', $this->tools($level)->instructions());
            $this->refused('/not allowed you to make elements/', 'create_custom_element', self::example(), $level);
        }

        self::assertSame($names, array_slice(array_column($this->tools()->all(), 'name'), -7));
        self::assertStringContainsString('element_guide', $this->tools()->instructions());
        self::assertFalse((new Tools($this->registry, $this->pages, self::MAKER))->has('create_custom_element'));
    }

    /**
     * The guide is all that an assistant knows, so it must be complete.
     */
    public function testTheGuideNamesEverything(): void
    {
        $guide = ElementTools::guide();
        $tags  = (new ReflectionClassConstant(TemplateChecker::class, 'TAGS'))->getValue();
        preg_match('/^\*\*Tags:\*\* (.+)\.$/m', $guide, $match);
        self::assertEqualsCanonicalizing($tags, explode(', ', $match[1]));

        foreach (['rename', 'remove', 'map', 'responsive', 'set', 'each'] as $step) {
            self::assertStringContainsString("{\"op\": \"$step\"", $guide);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function example(?string $guide = null): array
    {
        preg_match('/```json\n(.*?)```/s', $guide ?? ElementTools::guide(), $match);

        return json_decode($match[1], true, 64, JSON_THROW_ON_ERROR);
    }

    private function tools(string $access = self::MAKER): Tools
    {
        return new Tools($this->registry, $this->pages, $access, null, $this->elements);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function call(string $tool, array $arguments = [], string $access = self::MAKER): array
    {
        $arguments = json_decode((string) json_encode((object) $arguments, JSON_THROW_ON_ERROR));

        return json_decode((string) json_encode($this->tools($access)->call($tool, $arguments)), true);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function refused(string $reason, string $tool, array $arguments, string $access = self::MAKER): void
    {
        try {
            $this->call($tool, $arguments, $access);
        } catch (Refused $e) {
            self::assertMatchesRegularExpression($reason, $e->getMessage());

            return;
        }

        self::fail("$tool was not refused");
    }
}
