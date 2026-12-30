<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use Sitefactory\SFPageBuilder\Elements\Setting\ColorType;
use Sitefactory\SFPageBuilder\Elements\Setting\EmbedType;
use Sitefactory\SFPageBuilder\Elements\Setting\ListType;
use Sitefactory\SFPageBuilder\Elements\Setting\Setting;

/**
 * Everything the visual editor needs to know about elements and the page format. The editor has no list of its own,
 * so a new element or a changed rule reaches it without any change to its code.
 */
final class EditorSchema
{
    /** @var callable(string, string): string */
    private $translate;

    /**
     * @param null|callable(string, string): string $translate Gets a key such as "heading.settings.level.title" and
     *                                                         the English text, and returns the text to show.
     */
    public function __construct(private readonly Registry $registry, ?callable $translate = null)
    {
        $this->translate = $translate ?? static fn (string $key, string $english): string => $english;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schemaVersion' => Page::SCHEMA_VERSION,
            'root'          => Page::ROOT,
            'breakpoints'   => Breakpoint::ALL,
            'widths'        => Breakpoint::WIDTHS,
            'voidTags'      => TemplateChecker::VOID_TAGS,
            'booleans'      => array_keys(TemplateChecker::BOOLEAN_ATTRIBUTES),
            'idPattern'     => TemplateChecker::ID_VALUE,
            'colorPattern'  => ColorType::PATTERN,
            'url'           => ['pattern' => SafeUrl::PATTERN, 'maxLength' => SafeUrl::MAX_LENGTH],
            'media'         => ['pattern' => MediaUrl::PATTERN, 'sameSite' => MediaUrl::SAME_SITE],
            'embed'         => ['pattern' => EmbedType::PATTERN, 'providers' => EmbedType::PROVIDERS],
            'richText'      => [
                // A list of pairs, because PHP would write a tag without attributes and an empty object alike.
                'allowed'    => array_map(
                    static fn (string $tag, array $attributes): array => [$tag, $attributes],
                    array_keys(RichText::ALLOWED),
                    RichText::ALLOWED
                ),
                'dropped'    => RichText::DROPPED,
                'blocks'     => RichText::BLOCKS,
                'paragraphs' => RichText::PARAGRAPHS,
            ],
            'icons'         => $this->icons(),
            'styles'        => $this->styles(),
            'design'        => $this->settings(Design::settings(), 'design'),
            'elements'      => array_map($this->element(...), array_values($this->registry->all())),
        ];
    }

    /**
     * @return array{size: int, all: list<array<string, mixed>>}
     */
    private function icons(): array
    {
        $icons = [];

        foreach (Icons::all() as $name => $icon) {
            $icons[] = [
                'name'  => $name,
                'title' => ($this->translate)("icons.$name.title", $icon['title']),
                'words' => ($this->translate)("icons.$name.words", $icon['words']),
                'paths' => $icon['paths'],
            ];
        }

        return ['size' => Icons::SIZE, 'all' => $icons];
    }

    /**
     * @return array<string, mixed>
     */
    private function element(Definition $definition): array
    {
        return [
            'type'        => $definition->type,
            'version'     => $definition->version,
            'title'       => ($this->translate)("$definition->type.title", $definition->title),
            'description' => ($this->translate)("$definition->type.description", $definition->description),
            'group'       => $definition->group,
            'children'    => $definition->children,
            'groups'      => array_map(
                fn (string $name, string $title): array => [
                    'name'  => $name,
                    'title' => ($this->translate)("$definition->type.groups.$name.title", $title),
                ],
                array_keys($definition->groups),
                $definition->groups
            ),
            'settings'    => $this->settings($definition->settings, "$definition->type.settings"),
            'styles'      => $definition->looks,
            'template'    => $definition->template,
        ] + ($definition->label === null ? [] : ['label' => $definition->label]);
    }

    /**
     * @return array<string, mixed>
     */
    private function styles(): array
    {
        $styles = Styles::builtIn();
        $named  = [];

        foreach ($styles->groups as $name => $title) {
            $groups[] = ['name' => $name, 'title' => ($this->translate)("styles.groups.$name.title", $title)];
        }

        foreach ($styles->sets as $name => $set) {
            $sets[] = [
                'name'        => $name,
                'title'       => ($this->translate)("styles.sets.$name.title", $set['title']),
                'description' => ($this->translate)("styles.sets.$name.description", $set['description']),
            ];
        }

        foreach ($styles->all as $name => $style) {
            $named[] = [
                'name'        => $name,
                'type'        => $style->kind,
                'title'       => ($this->translate)("styles.$name.title", $style->title),
                'description' => ($this->translate)("styles.$name.description", $style->description),
                'group'       => $style->group,
                'css'         => $style->css,
            ] + $this->limits($style->limits, "styles.$name")
                + ($style->set === null ? [] : ['set' => $style->set])
                + ($style->needs === [] ? [] : ['needs' => $style->needs])
                + ($style->outer ? ['outer' => true] : []);
        }

        return ['groups' => $groups ?? [], 'sets' => $sets ?? [], 'all' => $named];
    }

    /**
     * @param array<string, mixed> $limits
     *
     * @return array<string, mixed>
     */
    private function limits(array $limits, string $key): array
    {
        foreach ($limits['options'] ?? [] as $i => $option) {
            $limits['options'][$i]['title'] = ($this->translate)(
                "$key.options.{$option['value']}",
                $option['title']
            );
        }

        return $limits;
    }

    /**
     * @param array<string, Setting> $settings
     *
     * @return list<array<string, mixed>>
     */
    private function settings(array $settings, string $key): array
    {
        return array_map(
            fn (Setting $setting): array => $this->setting($setting, "$key.$setting->name"),
            array_values($settings)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function setting(Setting $setting, string $key): array
    {
        $limits = $this->limits($setting->limits, $key);

        if ($setting->type instanceof ListType) {
            $limits['item'] = [
                'title'    => ($this->translate)("$key.item.title", $setting->type->itemTitle),
                'settings' => $this->settings($setting->type->settings, "$key.item.settings"),
            ];
        }

        if ($setting->condition !== null) {
            $limits['if'] = $setting->condition;
        }

        if ($setting->group !== null) {
            $limits['group'] = $setting->group;
        }

        return [
            'name'        => $setting->name,
            'type'        => $setting->kind,
            'title'       => ($this->translate)("$key.title", $setting->title),
            'description' => ($this->translate)("$key.description", $setting->description),
            'control'     => $setting->control,
            'responsive'  => $setting->responsive,
            'default'     => $setting->normalise($setting->default),
        ] + $limits;
    }
}
