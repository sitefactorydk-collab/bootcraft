<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use Sitefactory\SFPageBuilder\Elements\Setting\BooleanType;
use Sitefactory\SFPageBuilder\Elements\Setting\ChoiceType;
use Sitefactory\SFPageBuilder\Elements\Setting\IntegerType;
use Sitefactory\SFPageBuilder\Elements\Setting\LinkType;
use Sitefactory\SFPageBuilder\Elements\Setting\RichTextType;
use Sitefactory\SFPageBuilder\Elements\Setting\Setting;
use Sitefactory\SFPageBuilder\Elements\Setting\TextType;

/**
 * Checks the template of an element definition. docs/element-definitions.md describes the language.
 *
 * A template is data: it can choose tags, classes and attributes from fixed lists and place settings, but it
 * cannot run code or output anything unescaped.
 */
final class TemplateChecker
{
    /** Tags that may contain blocks such as paragraphs, and so formatted text and other elements. */
    private const CONTAINERS = [
        'div', 'section', 'article', 'aside', 'header', 'footer', 'nav', 'blockquote', 'figure', 'figcaption',
        'li', 'dd',
    ];

    private const TAGS = [
        ...self::CONTAINERS,
        'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'strong', 'em', 'small', 'cite', 'ul', 'ol', 'dl', 'dt',
        'a', 'hr', 'br',
    ];

    public const VOID_TAGS = ['hr', 'br'];

    private const ATTRIBUTE = '/^(title|lang|dir|role|aria-[a-z]+)$/D';

    private const CLASS_NAME = '/^[A-Za-z0-9_-]+$/D';

    private int $slots = 0;

    /**
     * @param array<string, Setting> $settings
     */
    private function __construct(private readonly array $settings)
    {
    }

    /**
     * @param array<string, Setting> $settings
     */
    public static function check(mixed $template, array $settings, bool $hasChildren): void
    {
        $checker = new self($settings);

        if (!is_array($template) || !array_key_exists('tag', $template)) {
            throw new InvalidDefinition('template must be one tag that contains everything else');
        }

        $checker->node($template, 'template', null, false);

        if ($checker->slots !== ($hasChildren ? 1 : 0)) {
            throw new InvalidDefinition($hasChildren
                ? 'template needs exactly one {"slot": "children"}, because the element can have children'
                : 'template has a slot, but the element cannot have children');
        }
    }

    private function node(mixed $node, string $where, ?string $parentTag, bool $insideLink): void
    {
        if (!Shape::isObject($node)) {
            throw new InvalidDefinition("$where must be an object");
        }

        if (array_key_exists('if', $node)) {
            $this->condition($node['if'], "$where/if");
        }

        if (array_key_exists('tag', $node)) {
            $this->tag($node, $where, $insideLink);

            return;
        }

        if (array_key_exists('text', $node)) {
            Shape::object($node, $where, ['text'], ['if']);
            $this->setting($node['text'], "$where/text", [TextType::class, IntegerType::class]);

            return;
        }

        $isRichText = array_key_exists('richText', $node);

        if ($isRichText) {
            Shape::object($node, $where, ['richText'], ['if']);
            $this->setting($node['richText'], "$where/richText", [RichTextType::class]);
        } elseif (($node['slot'] ?? null) === 'children') {
            // Children always belong to the page, so they may not disappear because of a setting.
            Shape::object($node, $where, ['slot']);
            $this->slots++;
        } else {
            throw new InvalidDefinition("$where must have one of: tag, text, richText, or slot with \"children\"");
        }

        if ($insideLink || !in_array($parentTag, self::CONTAINERS, true)) {
            throw new InvalidDefinition(
                "$where must be directly inside one of these tags, and not inside a link: "
                . implode(', ', self::CONTAINERS)
            );
        }
    }

    /**
     * @param array<string, mixed> $node
     */
    private function tag(array $node, string $where, bool $insideLink): void
    {
        Shape::object($node, $where, ['tag'], ['classes', 'attributes', 'link', 'content', 'if']);

        $tags = is_array($node['tag']) ? $this->tagMap($node['tag'], "$where/tag") : [$node['tag']];

        foreach ($tags as $tag) {
            if (!in_array($tag, self::TAGS, true)) {
                throw new InvalidDefinition("$where/tag must be one of: " . implode(', ', self::TAGS));
            }
        }

        if (is_array($node['tag']) && array_intersect($tags, ['a', ...self::VOID_TAGS]) !== []) {
            throw new InvalidDefinition("$where/tag must not choose between a, hr, br and other tags");
        }

        $isLink = $tags === ['a'];

        if ($isLink !== array_key_exists('link', $node)) {
            throw new InvalidDefinition("$where: \"link\" is needed on the tag a, and not allowed on other tags");
        }

        if ($isLink) {
            $this->setting($node['link'], "$where/link", [LinkType::class]);

            if ($insideLink) {
                throw new InvalidDefinition("$where: a link must not be inside another link");
            }
        }

        foreach (Shape::list($node['classes'] ?? [], "$where/classes") as $i => $entry) {
            $this->classEntry($entry, "$where/classes/$i");
        }

        $attributes = $node['attributes'] ?? [];

        if (!Shape::isObject($attributes)) {
            throw new InvalidDefinition("$where/attributes must be an object");
        }

        foreach ($attributes as $name => $value) {
            Shape::matching((string) $name, self::ATTRIBUTE, "$where/attributes: the name $name");
            $this->attribute($value, "$where/attributes/$name");
        }

        $content = Shape::list($node['content'] ?? [], "$where/content");

        if ($content !== [] && in_array($tags[0], self::VOID_TAGS, true)) {
            throw new InvalidDefinition("$where: the tag {$tags[0]} cannot have content");
        }

        foreach ($content as $i => $child) {
            // With a choice of tags, content must be allowed in each of them.
            $before = $this->slots;

            foreach ($tags as $tag) {
                $this->slots = $before;
                $this->node($child, "$where/content/$i", $tag, $insideLink || $isLink);
            }
        }
    }

    /**
     * @param array<string, mixed> $tag
     *
     * @return non-empty-list<mixed>
     */
    private function tagMap(array $tag, string $where): array
    {
        Shape::object($tag, $where, ['setting', 'map']);
        $setting = $this->setting($tag['setting'], "$where/setting", [ChoiceType::class, BooleanType::class]);
        $this->map($tag['map'], $setting, "$where/map");

        return array_values(array_unique($tag['map']));
    }

    private function classEntry(mixed $entry, string $where): void
    {
        if (is_string($entry)) {
            Shape::matching($entry, self::CLASS_NAME, $where);

            return;
        }

        $entry = Shape::object($entry, $where, [], ['setting', 'class', 'map', 'if', 'omitBase']);

        if (array_key_exists('if', $entry)) {
            $this->condition($entry['if'], "$where/if");
        }

        if (array_key_exists('class', $entry) === array_key_exists('map', $entry)) {
            throw new InvalidDefinition("$where needs either \"class\" or \"map\"");
        }

        if (!array_key_exists('setting', $entry)) {
            Shape::object($entry, $where, ['class'], ['if']);
            Shape::matching($entry['class'], self::CLASS_NAME, "$where/class");

            return;
        }

        $setting = $this->setting(
            $entry['setting'],
            "$where/setting",
            [ChoiceType::class, BooleanType::class, IntegerType::class],
            true
        );

        if (array_key_exists('omitBase', $entry)) {
            if (!$setting->responsive || $setting->type->problems($entry['omitBase']) !== []) {
                throw new InvalidDefinition("$where/omitBase must be a value of a responsive setting");
            }
        }

        if (array_key_exists('class', $entry)) {
            if ($setting->type instanceof BooleanType) {
                throw new InvalidDefinition("$where: use \"map\" with true and false for a setting that is on or off");
            }

            $this->classPattern($entry['class'], $setting, "$where/class");

            return;
        }

        $this->map($entry['map'], $setting, "$where/map");

        foreach ($entry['map'] as $key => $pattern) {
            if ($pattern !== '') {
                $this->classPattern($pattern, $setting, "$where/map/$key");
            }
        }
    }

    private function classPattern(mixed $pattern, Setting $setting, string $where): void
    {
        $sample = is_string($pattern) ? strtr($pattern, ['{value}' => 'x', '{infix}' => '']) : $pattern;
        Shape::matching($sample, self::CLASS_NAME, $where);

        if ($setting->responsive !== str_contains($pattern, '{infix}')) {
            throw new InvalidDefinition("$where must use {infix} if the setting is responsive, and only then");
        }

        if ($setting->type instanceof BooleanType && str_contains($pattern, '{value}')) {
            throw new InvalidDefinition("$where cannot use {value} for a setting that is on or off");
        }
    }

    private function attribute(mixed $value, string $where): void
    {
        if (is_string($value)) {
            return;
        }

        $value   = Shape::object($value, $where, ['setting'], ['map']);
        $hasMap  = array_key_exists('map', $value);
        $setting = $this->setting(
            $value['setting'],
            "$where/setting",
            $hasMap ? [ChoiceType::class, BooleanType::class] : [TextType::class, ChoiceType::class, IntegerType::class]
        );

        if ($hasMap) {
            $this->map($value['map'], $setting, "$where/map");
        }
    }

    private function condition(mixed $condition, string $where): void
    {
        $condition = Shape::object($condition, $where, ['setting'], ['is', 'isNot']);

        if (count($condition) === 1) {
            $this->setting(
                $condition['setting'],
                "$where/setting",
                [TextType::class, RichTextType::class, BooleanType::class, LinkType::class]
            );

            return;
        }

        $setting = $this->setting(
            $condition['setting'],
            "$where/setting",
            [ChoiceType::class, BooleanType::class, IntegerType::class]
        );

        foreach (['is', 'isNot'] as $key) {
            if (array_key_exists($key, $condition) && $setting->type->problems($condition[$key]) !== []) {
                throw new InvalidDefinition("$where/$key is not a possible value of {$setting->name}");
            }
        }
    }

    /**
     * A map must have an answer for every possible value.
     */
    private function map(mixed $map, Setting $setting, string $where): void
    {
        if (!is_array($map) || $map === []) {
            throw new InvalidDefinition("$where must be an object with a text for every value");
        }

        $keys   = array_map('strval', array_keys($map));
        $values = match (true) {
            $setting->type instanceof ChoiceType  => array_map('strval', $setting->type->values()),
            $setting->type instanceof BooleanType => ['true', 'false'],
            default                               => [],
        };

        if (array_filter($map, 'is_string') !== $map) {
            throw new InvalidDefinition("$where must contain only texts");
        }

        if (array_diff($keys, $values, ['*']) !== []) {
            throw new InvalidDefinition("$where has a value that {$setting->name} does not have");
        }

        if (!in_array('*', $keys, true) && ($values === [] || array_diff($values, $keys) !== [])) {
            throw new InvalidDefinition("$where must cover every value of {$setting->name}, or have a \"*\"");
        }
    }

    /**
     * @param class-string[] $types
     */
    private function setting(mixed $name, string $where, array $types, bool $mayBeResponsive = false): Setting
    {
        $setting = is_string($name) ? $this->settings[$name] ?? null : null;

        if ($setting === null) {
            throw new InvalidDefinition("$where must be the name of a setting of this element");
        }

        if (!in_array($setting->type::class, $types, true)) {
            throw new InvalidDefinition("$where: the setting $name has a type that cannot be used here");
        }

        if ($setting->responsive && !$mayBeResponsive) {
            throw new InvalidDefinition("$where: only classes can use $name, because it has a value per screen size");
        }

        return $setting;
    }
}
