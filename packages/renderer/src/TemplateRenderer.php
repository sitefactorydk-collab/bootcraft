<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

use Sitefactory\SFPageBuilder\Elements\Breakpoint;
use Sitefactory\SFPageBuilder\Elements\Condition;
use Sitefactory\SFPageBuilder\Elements\Definition;
use Sitefactory\SFPageBuilder\Elements\RichText;
use Sitefactory\SFPageBuilder\Elements\SafeUrl;
use Sitefactory\SFPageBuilder\Elements\Setting\ColorType;
use Sitefactory\SFPageBuilder\Elements\Setting\ListType;
use Sitefactory\SFPageBuilder\Elements\Setting\RichTextType;
use Sitefactory\SFPageBuilder\Elements\TemplateChecker;

/**
 * Fills in the template of an element. The definition has checked the template already.
 *
 * Every text, attribute and address is escaped here, whatever the page reader has checked before.
 */
final class TemplateRenderer
{
    public function __construct(private readonly LinkResolver $links)
    {
    }

    /**
     * @param array<string, mixed> $props    All settings of the element.
     * @param string               $children The rendered children.
     * @param string               $id       The id of the element.
     * @param StyleClasses|null    $styles   Null if the element has no styles.
     */
    public function render(
        Definition $definition,
        array $props,
        string $children,
        string $id,
        ?StyleClasses $styles = null
    ): string {
        $scope = new Scope($definition->settings, $props, $id, styles: $styles);

        return $this->node($definition->template, $scope, $children, true);
    }

    /**
     * @param array<string, mixed> $node
     */
    private function node(array $node, Scope $scope, string $children, bool $isOutermost = false): string
    {
        if (isset($node['if']) && !self::applies($node['if'], $scope)) {
            return '';
        }

        if (isset($node['text'])) {
            return self::escape((string) $scope->props[$node['text']]);
        }

        if (isset($node['richText'])) {
            return RichText::clean($scope->props[$node['richText']], $this->links->resolve(...));
        }

        if (isset($node['slot'])) {
            return $children;
        }

        if (isset($node['each'])) {
            return $this->each($node, $scope, $children);
        }

        $tag = $node['tag'];

        if (is_array($tag)) {
            $tag = self::mapped($tag['map'], $scope->props[$tag['setting']]);
        }

        $html = "<$tag" . $this->attributes($node, $scope, $isOutermost) . '>';

        if (in_array($tag, TemplateChecker::VOID_TAGS, true)) {
            return $html;
        }

        return $html . $this->content($node['content'] ?? [], $scope, $children) . "</$tag>";
    }

    /**
     * @param list<array<string, mixed>> $content
     */
    private function content(array $content, Scope $scope, string $children): string
    {
        $html = '';

        foreach ($content as $child) {
            $html .= $this->node($child, $scope, $children);
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function each(array $node, Scope $scope, string $children): string
    {
        $list = $scope->settings[$node['each']]->type;
        assert($list instanceof ListType);
        $html = '';

        foreach (array_values($scope->props[$node['each']]) as $i => $item) {
            $html .= $this->content($node['content'], $scope->inside($list->settings, $item, $i), $children);
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function attributes(array $node, Scope $scope, bool $isOutermost): string
    {
        $classes = [];

        foreach ($node['classes'] ?? [] as $entry) {
            array_push($classes, ...$this->classes($entry, $scope));
        }

        array_push($classes, ...$scope->styles?->for(isset($node['styles']), $isOutermost) ?? []);

        $attributes = ['class' => implode(' ', array_unique($classes))];

        if ($node['tag'] === 'button') {
            // Otherwise, it would send a form that happens to be around it.
            $attributes['type'] = 'button';
        }

        foreach ($node['attributes'] ?? [] as $name => $value) {
            $attributes[$name] = $this->attribute($name, $value, $scope);
        }

        $attributes['style'] = $this->variables($node['variables'] ?? [], $scope);

        if (isset($node['link'])) {
            $attributes += $this->link($scope->props[$node['link']]);
        }

        $html = '';

        foreach ($attributes as $name => $value) {
            $html .= match ($value) {
                '', false => '',
                true      => " $name",
                default   => " $name=\"" . self::escape($value) . '"',
            };
        }

        return $html;
    }

    private function attribute(string $name, mixed $value, Scope $scope): string|bool
    {
        if (!is_array($value)) {
            return $value;
        }

        if (isset($value['id'])) {
            return $scope->id($value['id']);
        }

        $setting = $scope->props[$value['setting']];

        if (isset(TemplateChecker::BOOLEAN_ATTRIBUTES[$name])) {
            return $setting === true;
        }

        if ($name === 'id') {
            return preg_match('/' . TemplateChecker::ID_VALUE . '/D', $setting) ? $setting : '';
        }

        if (isset($value['map'])) {
            return self::mapped($value['map'], $setting);
        }

        return $scope->settings[$value['setting']]->type instanceof ColorType
            ? ColorType::css($setting)
            : (string) $setting;
    }

    /**
     * Settings as CSS variables. A responsive one gives a variable for every screen size, so that a style sheet can
     * use "--columns-lg" without knowing whether somebody has set a value for exactly this size.
     *
     * @param array<string, array<string, string>> $variables
     */
    private function variables(array $variables, Scope $scope): string
    {
        $css = '';

        foreach ($variables as $name => $entry) {
            $value  = $scope->props[$entry['setting']];
            $values = [Breakpoint::BASE => $value];

            if ($scope->settings[$entry['setting']]->responsive) {
                $last = null;

                foreach (Breakpoint::ALL as $breakpoint) {
                    $values[$breakpoint] = $last = $value[$breakpoint] ?? $last;
                }
            }

            foreach ($values as $breakpoint => $single) {
                // Whatever came past the checks must not be able to end this value and start something else.
                if (preg_match('/^(#|global:)?[A-Za-z0-9_-]+$/D', (string) $single)) {
                    $css .= $name . ($breakpoint === Breakpoint::BASE ? '' : "-$breakpoint")
                        . ':' . ColorType::css((string) $single) . ($entry['unit'] ?? '') . ';';
                }
            }
        }

        return $css;
    }

    /**
     * @param array{url: string, newTab: bool} $link
     *
     * @return array<string, string>
     */
    private function link(array $link): array
    {
        $url = $link['url'] !== '' && SafeUrl::isSafe($link['url']) ? $this->links->resolve($link['url']) : '';

        if ($url === '' || !SafeUrl::isSafe($url)) {
            return [];
        }

        return ['href' => $url] + ($link['newTab'] ? ['target' => '_blank', 'rel' => 'noopener'] : []);
    }

    /**
     * @param string|array<string, mixed> $entry
     *
     * @return string[]
     */
    private function classes(string|array $entry, Scope $scope): array
    {
        if (is_string($entry)) {
            return [$entry];
        }

        if (isset($entry['if']) && !self::applies($entry['if'], $scope)) {
            return [];
        }

        if (!isset($entry['setting'])) {
            return [$entry['class']];
        }

        $value   = $scope->props[$entry['setting']];
        $values  = $scope->settings[$entry['setting']]->responsive ? $value : [Breakpoint::BASE => $value];
        $classes = [];

        foreach ($values as $breakpoint => $single) {
            $isBase = $breakpoint === Breakpoint::BASE;

            if ($isBase && array_key_exists('omitBase', $entry) && $entry['omitBase'] === $single) {
                continue;
            }

            $pattern   = $entry['class'] ?? self::mapped($entry['map'], $single);
            $classes[] = strtr($pattern, [
                '{infix}' => $isBase ? '' : "-$breakpoint",
                '{value}' => is_bool($single) ? '' : (string) $single,
            ]);
        }

        return array_values(array_filter($classes, static fn (string $class): bool => $class !== ''));
    }

    /**
     * @param array<mixed> $condition One condition or a list of them.
     */
    private static function applies(array $condition, Scope $scope): bool
    {
        foreach (Condition::all($condition) as $single) {
            if (!self::singleApplies($single, $scope)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private static function singleApplies(array $condition, Scope $scope): bool
    {
        $value = $scope->props[$condition['setting']];

        if (array_key_exists('is', $condition) && $value !== $condition['is']) {
            return false;
        }

        if (array_key_exists('isNot', $condition)) {
            return $value !== $condition['isNot'];
        }

        if (array_key_exists('is', $condition)) {
            return true;
        }

        $type = $scope->settings[$condition['setting']]->type;

        // Without a comparison, the question is whether the setting holds anything.
        return match (true) {
            is_bool($value)               => $value,
            $type instanceof ListType     => $value !== [],
            is_array($value)              => $value['url'] !== '',
            $type instanceof RichTextType => !RichText::isEmpty($value),
            default                       => trim($value) !== '',
        };
    }

    /**
     * @param array<int|string, string> $map
     */
    private static function mapped(array $map, mixed $value): string
    {
        $key = is_bool($value) ? ($value ? 'true' : 'false') : $value;

        return $map[$key] ?? $map['*'];
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
