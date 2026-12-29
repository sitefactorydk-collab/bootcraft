<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * A whole number between two limits.
 */
final class IntegerType implements SettingType
{
    public function __construct(private readonly int $min, private readonly int $max)
    {
    }

    public function controls(): array
    {
        return ['number', 'slider'];
    }

    public function problems(mixed $value): array
    {
        return is_int($value) && $value >= $this->min && $value <= $this->max
            ? []
            : ["must be a whole number from $this->min to $this->max"];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return ['type' => 'integer', 'minimum' => $this->min, 'maximum' => $this->max];
    }
}
