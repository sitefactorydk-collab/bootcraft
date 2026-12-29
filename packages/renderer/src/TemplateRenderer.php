<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

use Sitefactory\SFPageBuilder\Elements\Breakpoint;
use Sitefactory\SFPageBuilder\Elements\Definition;
use Sitefactory\SFPageBuilder\Elements\RichText;
use Sitefactory\SFPageBuilder\Elements\SafeUrl;
use Sitefactory\SFPageBuilder\Elements\Setting\RichTextType;
use Sitefactory\SFPageBuilder\Elements\Setting\Setting;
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
     */
    public function render(Definition $definition, array $props, string $children): string
    {
        return $this->node($definition->template, $definition->settings, $props, $children);
    }

    /**
     * @param array<string, mixed>   $node
     * @param array<string, Setting> $settings
     * @param array<string, mixed>   $props
     */
    private function node(array $node, array $settings, array $props, string $children): string
    {
        if (isset($node['if']) && !$this->applies($node['if'], $settings, $props)) {
            return '';
        }

        if (isset($node['text'])) {
            return self::escape((string) $props[$node['text']]);
        }

        if (isset($node['richText'])) {
            return RichText::clean($props[$node['richText']], $this->links->resolve(...));
        }

        if (isset($node['slot'])) {
            return $children;
        }

        $tag = $node['tag'];

        if (is_array($tag)) {
            $tag = self::mapped($tag['map'], $props[$tag['setting']]);
        }

        $html = "<$tag" . $this->attributes($node, $settings, $props) . '>';

        if (in_array($tag, TemplateChecker::VOID_TAGS, true)) {
            return $html;
        }

        foreach ($node['content'] ?? [] as $child) {
            $html .= $this->node($child, $settings, $props, $children);
        }

        return "$html</$tag>";
    }

    /**
     * @param array<string, mixed>   $node
     * @param array<string, Setting> $settings
     * @param array<string, mixed>   $props
     */
    private function attributes(array $node, array $settings, array $props): string
    {
        $classes = [];

        foreach ($node['classes'] ?? [] as $entry) {
            array_push($classes, ...$this->classes($entry, $settings, $props));
        }

        $attributes = ['class' => implode(' ', array_unique($classes))];

        foreach ($node['attributes'] ?? [] as $name => $value) {
            if (is_array($value)) {
                $setting = $props[$value['setting']];
                $value   = isset($value['map']) ? self::mapped($value['map'], $setting) : (string) $setting;
            }

            $attributes[$name] = $value;
        }

        if (isset($node['link'])) {
            $attributes += $this->link($props[$node['link']]);
        }

        $html = '';

        foreach ($attributes as $name => $value) {
            $html .= $value === '' ? '' : " $name=\"" . self::escape($value) . '"';
        }

        return $html;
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
     * @param array<string, Setting>      $settings
     * @param array<string, mixed>        $props
     *
     * @return string[]
     */
    private function classes(string|array $entry, array $settings, array $props): array
    {
        if (is_string($entry)) {
            return [$entry];
        }

        if (isset($entry['if']) && !$this->applies($entry['if'], $settings, $props)) {
            return [];
        }

        if (!isset($entry['setting'])) {
            return [$entry['class']];
        }

        $value   = $props[$entry['setting']];
        $values  = $settings[$entry['setting']]->responsive ? $value : [Breakpoint::BASE => $value];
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
     * @param array<string, mixed>   $condition
     * @param array<string, Setting> $settings
     * @param array<string, mixed>   $props
     */
    private function applies(array $condition, array $settings, array $props): bool
    {
        $value = $props[$condition['setting']];

        if (array_key_exists('is', $condition) && $value !== $condition['is']) {
            return false;
        }

        if (array_key_exists('isNot', $condition)) {
            return $value !== $condition['isNot'];
        }

        if (array_key_exists('is', $condition)) {
            return true;
        }

        // Without a comparison, the question is whether the setting holds anything.
        return match (true) {
            is_bool($value)  => $value,
            is_array($value) => $value['url'] !== '',
            $settings[$condition['setting']]->type instanceof RichTextType => !RichText::isEmpty($value),
            default          => trim($value) !== '',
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
