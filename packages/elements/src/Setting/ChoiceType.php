<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * One value from a fixed list. The values are safe to use in a class name.
 */
final class ChoiceType implements SettingType
{
    /**
     * @param array<int, array{value: int|string, title: string}> $options
     */
    public function __construct(public readonly array $options)
    {
    }

    /**
     * @return list<int|string>
     */
    public function values(): array
    {
        return array_column($this->options, 'value');
    }

    public function controls(): array
    {
        return ['select', 'buttons'];
    }

    public function problems(mixed $value): array
    {
        return in_array($value, $this->values(), true)
            ? []
            : ['must be one of: ' . implode(', ', array_map('json_encode', $this->values()))];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return ['enum' => $this->values()];
    }
}
