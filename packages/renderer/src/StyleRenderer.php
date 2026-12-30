<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

use Sitefactory\SFPageBuilder\Elements\Breakpoint;
use Sitefactory\SFPageBuilder\Elements\Node;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Elements\Styles;

/**
 * Turns the styles of a page into CSS: only what this page needs, from the smallest screens to the largest. The editor
 * must make exactly the same; tests/editor/styles.test.ts compares them.
 */
final class StyleRenderer
{
    private readonly Styles $styles;

    public function __construct(
        private readonly Registry $registry,
        private readonly MediaResolver $media = new PlainMedia()
    ) {
        $this->styles = Styles::builtIn();
    }

    public function render(Page $page): string
    {
        $rules = array_fill_keys(Breakpoint::ALL, '');
        $exact = $rules;
        $this->collect($page->root, $rules, $exact);

        $css = '';

        foreach (Breakpoint::ALL as $i => $breakpoint) {
            $from = Breakpoint::WIDTHS[$breakpoint];
            $next = Breakpoint::ALL[$i + 1] ?? null;
            // As in Bootstrap, because a browser window can be 767.5 px wide.
            $to   = $next === null ? '' : '(max-width:' . (Breakpoint::WIDTHS[$next] - 1) . '.98px)';
            $min  = $from === 0 ? '' : "(min-width:{$from}px)";
            $css .= self::media($min, $rules[$breakpoint])
                . self::media(implode(' and ', array_filter([$min, $to])), $exact[$breakpoint]);
        }

        return $css;
    }

    private static function media(string $condition, string $rules): string
    {
        return $condition === '' || $rules === '' ? $rules : "@media $condition{{$rules}}";
    }

    /**
     * @param Node[]                $nodes
     * @param array<string, string> $rules Rules that apply from a screen size upwards.
     * @param array<string, string> $exact Rules that apply to one screen size only.
     */
    private function collect(array $nodes, array &$rules, array &$exact): void
    {
        foreach ($nodes as $node) {
            if ($node->unavailable !== null || $this->registry->get($node->type) === null) {
                continue;
            }

            $values = $this->complete($node->styles);
            $inner  = StyleClasses::inner($node->id);
            $outer  = StyleClasses::outer($node->id);
            $last   = [];

            foreach (Breakpoint::ALL as $breakpoint) {
                [$here, $only] = ['', ''];

                foreach ($this->styles->all as $name => $style) {
                    $value = $values[$name][$breakpoint] ?? null;

                    if ($style->outer) {
                        $last[$name] = $value ?? $last[$name] ?? null;
                        $only .= $last[$name] === null ? '' : self::declaration($style->css($last[$name]));
                    } elseif ($value !== null) {
                        $here .= self::declaration($style->css($value, $this->media->resolveMedia(...)));
                    }
                }

                // Twice the class, so that it counts more than what Bootstrap and templates say, for example about
                // a button under the mouse.
                $rules[$breakpoint] .= $here === '' ? '' : ".$inner.$inner{{$here}}";
                $exact[$breakpoint] .= $only === '' ? '' : ".$outer.$outer{{$only}}";
            }

            $this->collect($node->children, $rules, $exact);
        }
    }

    private static function declaration(string $css): string
    {
        return $css === '' ? '' : "$css;";
    }

    /**
     * Adds what the styles need to work. A border, for example, is only seen if it has a line.
     *
     * @param array<string, array<string, mixed>> $values
     *
     * @return array<string, array<string, mixed>>
     */
    private function complete(array $values): array
    {
        foreach (array_keys($values) as $name) {
            foreach ($this->styles->all[$name]->needs as $needed => $value) {
                $values[$needed] = ($values[$needed] ?? []) + [Breakpoint::BASE => $value];
            }
        }

        return $values;
    }
}
