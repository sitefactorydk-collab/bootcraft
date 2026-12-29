<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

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
            'voidTags'      => TemplateChecker::VOID_TAGS,
            'url'           => ['pattern' => SafeUrl::PATTERN, 'maxLength' => SafeUrl::MAX_LENGTH],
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
            'elements'      => array_map($this->element(...), array_values($this->registry->all())),
        ];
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
            'settings'    => array_map(
                fn (Setting $setting): array => $this->setting($setting, "$definition->type.settings.$setting->name"),
                array_values($definition->settings)
            ),
            'template'    => $definition->template,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function setting(Setting $setting, string $key): array
    {
        $limits = $setting->limits;

        foreach ($limits['options'] ?? [] as $i => $option) {
            $limits['options'][$i]['title'] = ($this->translate)(
                "$key.options.{$option['value']}",
                $option['title']
            );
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
