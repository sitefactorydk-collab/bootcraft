<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * Everything about the look of elements that is the same for all of them: spacing, text, background, border, shadow
 * and visibility. An element stores it under "styles", apart from its own settings in "props".
 *
 * A change that pages from before would not survive needs a new Page::SCHEMA_VERSION.
 */
final class Styles
{
    private static ?self $builtIn = null;

    /**
     * @param array<string, string>                                    $groups Name => title, in order.
     * @param array<string, array{title: string, description: string}> $sets
     * @param array<string, Style>                                     $all
     */
    private function __construct(
        public readonly array $groups,
        public readonly array $sets,
        public readonly array $all
    ) {
    }

    public static function builtIn(): self
    {
        if (self::$builtIn === null) {
            $json = (string) file_get_contents(dirname(__DIR__) . '/resources/styles.json');
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
            $all  = [];

            foreach ($data['styles'] as $name => $style) {
                $all[$name] = Style::fromArray($name, $style);
            }

            $groups        = array_map(static fn (array $group): string => $group['title'], $data['groups']);
            self::$builtIn = new self($groups, $data['sets'], $all);
        }

        return self::$builtIn;
    }

    /**
     * The names that a definition means: "marginTop", or "@spacing" for a whole group.
     *
     * @return string[]
     */
    public function named(mixed $entries, string $where): array
    {
        $names = [];

        foreach (Shape::list($entries, $where) as $entry) {
            $found = array_keys(array_filter(
                $this->all,
                static fn (Style $style): bool => $entry === $style->name || $entry === "@$style->group"
            ));

            if ($found === []) {
                throw new InvalidDefinition("$where: every entry must be the name of a style, or one of @"
                    . implode(', @', array_keys($this->groups)));
            }

            array_push($names, ...$found);
        }

        // In the order of the file.
        return array_values(array_intersect(array_keys($this->all), $names));
    }

    /**
     * @param array<string, array<string, mixed>> $styles Checked values.
     *
     * @return array<string, array<string, mixed>> In a fixed order, without empty ones.
     */
    public function normalise(array $styles): array
    {
        $ordered = [];

        foreach ($this->all as $name => $style) {
            $ordered[$name] = $style->normalise($styles[$name] ?? []);
        }

        return array_filter($ordered);
    }
}
