<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements;

use Sitefactory\Bootcraft\Elements\Setting\ListType;
use Sitefactory\Bootcraft\Elements\Setting\Setting;

/**
 * What can be saved on pages for an element. With this, a new version can be tried on it before anybody uses it.
 */
final class Samples
{
    /** Numbers are all tried, unless there are more than this. Then only some between the limits are. */
    private const ALL_NUMBERS = 200;

    private const SOME_NUMBERS = 40;

    private const LONGEST_TEXT = 100_000;

    /**
     * Settings of the element with every kind of value that each of them can have, one after the other.
     *
     * @return iterable<array<string, mixed>>
     */
    public static function of(Definition $definition): iterable
    {
        yield from self::ofAll($definition->settings);
    }

    /**
     * The element with the examples of its settings, for previews.
     */
    public static function example(Definition $definition): Node
    {
        $props = array_map(
            static fn (Setting $setting): mixed => $setting->normalise($setting->example ?? $setting->default),
            $definition->settings
        );

        return new Node('example', $definition->type, $definition->version, $props, []);
    }

    /**
     * Everything about settings that decides which values are possible, without texts and order.
     *
     * @param array<string, Setting> $settings
     *
     * @return array<string, mixed>
     */
    public static function storedSettings(array $settings): array
    {
        ksort($settings);

        return array_map(static function (Setting $setting): array {
            $limits = $setting->limits;

            if (isset($limits['options'])) {
                $limits['options'] = array_column($limits['options'], 'value');
                usort($limits['options'], static fn (int|string $a, int|string $b): int => strcmp("$a", "$b"));
            }

            ksort($limits);

            return [
                $setting->kind,
                $limits,
                $setting->responsive,
                $setting->normalise($setting->default),
                $setting->type instanceof ListType ? self::storedSettings($setting->type->settings) : null,
            ];
        }, $settings);
    }

    /**
     * @param array<string, Setting> $settings
     *
     * @return iterable<array<string, mixed>>
     */
    private static function ofAll(array $settings): iterable
    {
        $defaults = array_map(
            static fn (Setting $setting): mixed => $setting->normalise($setting->default),
            $settings
        );

        yield $defaults;

        foreach ($settings as $name => $setting) {
            foreach (self::values($setting) as $value) {
                yield [$name => $setting->responsive ? array_fill_keys(Breakpoint::ALL, $value) : $value] + $defaults;
            }
        }
    }

    /**
     * @return iterable<mixed>
     */
    private static function values(Setting $setting): iterable
    {
        $longest = min($setting->limits['maxLength'] ?? 0, self::LONGEST_TEXT);

        if ($setting->type instanceof ListType) {
            yield [];

            $last = [];

            foreach (self::ofAll($setting->type->settings) as $entry) {
                $last = $last === [] ? $entry : $last;
                yield [$entry];
            }

            yield array_fill(0, $setting->type->maxItems, $last);

            return;
        }

        yield from match ($setting->kind) {
            'text'     => ['', substr('A & <i> "b"', 0, $longest), str_repeat('x', $longest)],
            'html'     => ['', '<b>A</b>'],
            'richText' => $longest < 8 ? [''] : ['', '<p>' . str_repeat('x', $longest - 7) . '</p>'],
            'integer'  => self::numbers($setting->limits['min'], $setting->limits['max']),
            'boolean'  => [true, false],
            'choice'   => array_column($setting->limits['options'], 'value'),
            'link'     => [['url' => '', 'newTab' => false], ['url' => '/a?b=1&c=2', 'newTab' => true]],
            'color'    => ['', '#0b6b61'],
            'image'    => [
                ['src' => '', 'width' => 0, 'height' => 0],
                ['src' => '/a.jpg?b=1&c=2', 'width' => 0, 'height' => 0],
                ['src' => 'images/a.jpg', 'width' => 600, 'height' => 400],
                ...(($setting->limits['sameSite'] ?? false)
                    ? []
                    : [['src' => 'https://example.com/a.jpg', 'width' => 0, 'height' => 0]]),
            ],
            'file'     => [['src' => ''], ['src' => 'images/a']],
            'icon'     => ['', 'star'],
            'field'    => ['', 'opening-hours'],
            'menu'     => ['', 'mainmenu'],
            'embed'    => ['', 'youtube:M7lc1UVf-VE', 'vimeo:76979871:abcdef1234'],
        };
    }

    /**
     * @return int[]
     */
    private static function numbers(int $min, int $max): array
    {
        return $max - $min <= self::ALL_NUMBERS
            ? range($min, $max)
            : [...range($min, $max, intdiv($max - $min, self::SOME_NUMBERS)), $max];
    }
}
