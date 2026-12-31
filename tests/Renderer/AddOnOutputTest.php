<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Renderer;

use Error;
use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\Node;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Renderer\ElementContext;
use Sitefactory\Bootcraft\Renderer\ElementOutput;
use Sitefactory\Bootcraft\Renderer\LinkResolver;
use Sitefactory\Bootcraft\Renderer\OutputProvider;
use Sitefactory\Bootcraft\Renderer\PageRenderer;
use Throwable;

/**
 * Loops, ids and variables in templates, and the PHP that add-ons can bring.
 */
final class AddOnOutputTest extends TestCase
{
    private Registry $registry;

    protected function setUp(): void
    {
        $this->registry = Registry::builtIn();
        $this->registry->addDirectory(dirname(__DIR__) . '/fixtures/addon');
    }

    public function testLoopsIdsAndVariables(): void
    {
        $step = static fn (string $label, array $props = []): array => $props
            + ['label' => $label, 'hasHelp' => false, 'help' => '', 'done' => false, 'anchor' => ''];
        $html = $this->render([
            'title'  => '',
            'phases' => [
                ['title' => 'A <1>', 'tint' => '#112233', 'steps' => [
                    $step('One', ['done' => true, 'anchor' => 'first']),
                    $step(''),
                    $step('Two', ['hasHelp' => true, 'help' => '<p>Text</p>', 'anchor' => 'not an id']),
                ]],
                ['title' => 'B', 'tint' => '', 'steps' => []],
            ],
            'columns' => ['base' => 1, 'md' => 2, 'xl' => 3],
        ]);

        self::assertSame(
            '<div class="steps" data-steps="all" data-accent="#0b6b61" style="--steps-accent:#0b6b61;'
            . '--steps-columns:1;--steps-columns-sm:1;--steps-columns-md:2;--steps-columns-lg:2;--steps-columns-xl:3;'
            . '--steps-columns-xxl:3;--steps-gap:20px;"><p>20</p>'
            . '<section aria-labelledby="bootcraft-e1-phase-0" style="--steps-tint:#112233;">'
            . '<h4 id="bootcraft-e1-phase-0">A &lt;1&gt;<small>20</small></h4>'
            . '<div id="first">'
            . '<input type="checkbox" id="bootcraft-e1-tick-0-0" checked aria-describedby="bootcraft-e1-help-0-0">'
            . '<label for="bootcraft-e1-tick-0-0">One</label></div>'
            . '<div><input type="checkbox" id="bootcraft-e1-tick-0-2" aria-describedby="bootcraft-e1-help-0-2">'
            . '<label for="bootcraft-e1-tick-0-2">Two</label>'
            . '<div id="bootcraft-e1-help-0-2" hidden><p>Text</p></div></div>'
            . '</section>'
            . '<section aria-labelledby="bootcraft-e1-phase-1">'
            . '<h4 id="bootcraft-e1-phase-1">B<small>20</small></h4></section>'
            . '<button class="btn" type="button" disabled></button></div>',
            $html
        );
    }

    /**
     * The renderer must be safe on its own, so this skips the page reader and its checks.
     */
    public function testUncheckedValuesCannotBreakOut(): void
    {
        $attack = '"><script>alert(1)</script>;x:url(//evil)';
        $html   = $this->render([
            'title'   => $attack,
            'accent'  => $attack,
            'gap'     => $attack,
            'columns' => ['base' => $attack],
            'phases'  => [['title' => $attack, 'tint' => 'red;background:url(//evil)', 'steps' => [
                ['label' => $attack, 'hasHelp' => true, 'help' => $attack, 'done' => $attack, 'anchor' => $attack],
            ]]],
        ], null, null, $attack);

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('style=', $html);
        self::assertStringNotContainsString(' checked', $html);
        self::assertStringNotContainsString('id=""', $html);
        self::assertSame(1, substr_count($html, '<h4 id="bootcraft-&quot;&gt;&lt;script&gt;'));
    }

    public function testAnAddOnCanChangeSettingsAndAddHtml(): void
    {
        $output = new class extends ElementOutput {
            public function prepare(array $props, ElementContext $context): array
            {
                return ['title' => $context->uniqueId('top') . ' <b> ' . $context->uniqueId('top')];
            }

            public function finish(string $html, array $props, ElementContext $context): string
            {
                return $html . "<i>$context->id|{$props['gap']}|{$context->url('/a')}|{$context->url('javascript:x')}|"
                    . $context->richText('<p onclick="x">a <a href="/a">b</a></p>') . '</i>';
            }
        };
        $links = new class implements LinkResolver {
            public function resolve(string $url): string
            {
                return $url === '' ? '' : "/site$url";
            }
        };
        $html = $this->render([], $output, null, 'e1', $links);

        // What prepare() returns is still escaped.
        self::assertStringContainsString('<h3>top &lt;b&gt; top-2</h3>', $html);
        self::assertStringEndsWith('</div><i>e1|20|/site/a||<p>a <a href="/site/a">b</a></p></i>', $html);
    }

    public function testFaultyPhpIsReportedAndTheTemplateIsShown(): void
    {
        $expected = $this->render(['title' => 'Still here']);
        $faults   = [
            new class extends ElementOutput {
                public function prepare(array $props, ElementContext $context): array
                {
                    throw new Error('Broken');
                }
            },
            new class extends ElementOutput {
                public function prepare(array $props, ElementContext $context): array
                {
                    return ['phases' => 'not a list'];
                }
            },
            new class extends ElementOutput {
                public function finish(string $html, array $props, ElementContext $context): string
                {
                    return $this->missing();
                }
            },
        ];

        foreach ($faults as $output) {
            $errors = [];
            $html   = $this->render(
                ['title' => 'Still here'],
                $output,
                static function (string $type, Throwable $e) use (&$errors): void {
                    $errors[] = $type;
                }
            );

            self::assertSame($expected, $html);
            self::assertSame(['example/steps'], $errors);
        }

        // Without anyone to tell, it is still not a reason to stop.
        self::assertSame($expected, $this->render(['title' => 'Still here'], $faults[0]));
    }

    /**
     * @param array<string, mixed> $props
     */
    private function render(
        array $props,
        ?ElementOutput $output = null,
        ?callable $onError = null,
        string $id = 'e1',
        ?LinkResolver $links = null
    ): string {
        $defaults = [];

        foreach ($this->registry->get('example/steps')->settings as $name => $setting) {
            $defaults[$name] = $setting->normalise($setting->default);
        }

        $provider = new class ($output) implements OutputProvider {
            public function __construct(private readonly ?ElementOutput $output)
            {
            }

            public function getOutput(string $type): ?ElementOutput
            {
                return $this->output;
            }
        };
        $renderer = $links === null
            ? new PageRenderer($this->registry, outputs: $provider, onError: $onError)
            : new PageRenderer($this->registry, $links, $provider, $onError);

        return $renderer->render(new Page([new Node($id, 'example/steps', 1, $props + $defaults, [])]));
    }
}
