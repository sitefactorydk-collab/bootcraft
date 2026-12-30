<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use stdClass;

/**
 * Describes pages and elements as JSON Schema (draft 2020-12), made from the element definitions.
 *
 * Three rules cannot be expressed in JSON Schema, and only PageReader checks them: ids are unique, formatted text
 * holds only allowed tags, and a page has a limited size and depth.
 */
final class JsonSchema
{
    private const DIALECT = 'https://json-schema.org/draft/2020-12/schema';

    /** A colon cannot occur in a type. */
    private const STYLE = 'style:';

    public function __construct(private readonly Registry $registry)
    {
    }

    /**
     * The schema of a whole page.
     *
     * @return array<string, mixed>
     */
    public function page(): array
    {
        $elements = [];

        foreach ($this->registry->all() as $definition) {
            $elements[self::key($definition->type)] = $this->element($definition);
        }

        foreach (Styles::builtIn()->all as $name => $style) {
            $elements[self::STYLE . $name] = $style->jsonSchema();
        }

        return [
            '$schema'              => self::DIALECT,
            'title'                => 'Page',
            'description'          => 'A page made of nested elements. Settings that are left out get their default.',
            'type'                 => 'object',
            'properties'           => [
                'schemaVersion' => [
                    'description' => 'Version of the page format.',
                    'const'       => Page::SCHEMA_VERSION,
                ],
                'root'          => [
                    'description' => 'The top level of the page, from top to bottom.',
                    'type'        => 'array',
                    'items'       => $this->anyOf(
                        fn (Definition $definition): bool => in_array($definition->type, Page::ROOT, true)
                    ),
                ],
            ],
            'required'             => ['schemaVersion', 'root'],
            'additionalProperties' => false,
            '$defs'                => $elements,
        ];
    }

    /**
     * The schema of the settings of one element, without anything around it.
     *
     * @return array<string, mixed>
     */
    public function settings(Definition $definition): array
    {
        $properties = [];

        foreach ($definition->settings as $name => $setting) {
            $properties[$name] = $setting->jsonSchema();
        }

        return [
            'description'          => "The settings of $definition->type.",
            'type'                 => 'object',
            'properties'           => $properties === [] ? new stdClass() : $properties,
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function element(Definition $definition): array
    {
        $children = $this->anyOf(fn (Definition $child): bool => $definition->accepts($child));

        return [
            'title'                => $definition->title,
            'description'          => $definition->description,
            'type'                 => 'object',
            'properties'           => [
                'id'       => [
                    'description' => 'Identifies the element. It must be unique on the page.',
                    'type'        => 'string',
                    'pattern'     => PageReader::ID,
                ],
                'type'     => ['description' => 'The type of element.', 'const' => $definition->type],
                'version'  => [
                    'description' => 'Version of the settings of this element type.',
                    'const'       => $definition->version,
                ],
                'props'    => $this->settings($definition),
                'styles'   => [
                    'description'          => 'The look of the element, apart from its settings. It can be left out.',
                    'type'                 => 'object',
                    'properties'           => array_combine($definition->looks, array_map(
                        static fn (string $name): array => ['$ref' => '#/$defs/' . self::STYLE . $name],
                        $definition->looks
                    )) ?: new stdClass(),
                    'additionalProperties' => false,
                ],
                'children' => ['description' => 'The elements inside this one, in order.', 'type' => 'array']
                    + ($children === false ? ['maxItems' => 0] : ['items' => $children]),
            ],
            'required'             => ['id', 'type', 'version', 'props', 'children'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param callable(Definition): bool $isAllowed
     *
     * @return array<string, mixed>|false
     */
    private function anyOf(callable $isAllowed): array|false
    {
        $references = [];

        foreach (array_filter($this->registry->all(), $isAllowed) as $definition) {
            $references[] = ['$ref' => '#/$defs/' . self::key($definition->type)];
        }

        return $references === [] ? false : ['anyOf' => $references];
    }

    /**
     * A slash would need escaping in a reference. A dot cannot occur in a type, so names stay unique.
     */
    private static function key(string $type): string
    {
        return str_replace('/', '.', $type);
    }
}
