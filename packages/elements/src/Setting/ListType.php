<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

use Sitefactory\SFPageBuilder\Elements\Shape;

/**
 * A list of entries that all have the same settings, for example questions with answers. An entry can hold lists, too.
 */
final class ListType implements SettingType
{
    /** How many lists can be inside each other. */
    public const MAX_DEPTH = 3;

    public const MAX_ITEMS = 500;

    /**
     * @param string                 $itemTitle What one entry is called, for example "Question".
     * @param array<string, Setting> $settings  The settings of every entry.
     */
    public function __construct(
        public readonly string $itemTitle,
        public readonly array $settings,
        public readonly int $maxItems
    ) {
    }

    public function controls(): array
    {
        // "table" needs a list of rows with one list of cells with one text. Setting checks that.
        return ['list', 'table'];
    }

    public function problems(mixed $value): array
    {
        return array_map(
            static fn (array $problem): string => trim("$problem[0] $problem[1]"),
            $this->problemsBelow($value)
        );
    }

    /**
     * @return list<array{string, string}> Path below the list, and what is wrong there.
     */
    public function problemsBelow(mixed $value): array
    {
        if (!Shape::isList($value)) {
            return [['', 'must be a list']];
        }

        if (count($value) > $this->maxItems) {
            return [['', "must not have more than $this->maxItems entries"]];
        }

        $problems = [];

        foreach ($value as $i => $item) {
            if (!Shape::isObject($item)) {
                $problems[] = ["/$i", 'has an entry that is not an object with settings'];
                continue;
            }

            if (array_diff_key($item, $this->settings) !== []) {
                $problems[] = [
                    "/$i",
                    'has an entry with an unknown setting; it can have: ' . implode(', ', array_keys($this->settings)),
                ];
            }

            foreach (array_intersect_key($this->settings, $item) as $name => $setting) {
                foreach ($setting->problems($item[$name]) as [$path, $message]) {
                    $problems[] = ["/$i/$name$path", "– $setting->title $message"];
                }
            }
        }

        return $problems;
    }

    public function normalise(mixed $value): mixed
    {
        return array_map(
            fn (array $item): array => array_map(
                static fn (Setting $setting): mixed => $setting->normalise(
                    array_key_exists($setting->name, $item) ? $item[$setting->name] : $setting->default
                ),
                $this->settings
            ),
            $value
        );
    }

    public function jsonSchema(): array
    {
        return [
            'type'     => 'array',
            'maxItems' => $this->maxItems,
            'items'    => [
                'title'                => $this->itemTitle,
                'type'                 => 'object',
                'properties'           => array_map(
                    static fn (Setting $setting): array => $setting->jsonSchema(),
                    $this->settings
                ),
                'additionalProperties' => false,
            ],
        ];
    }
}
