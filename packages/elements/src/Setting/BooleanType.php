<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * On or off.
 */
final class BooleanType implements SettingType
{
    public function controls(): array
    {
        return ['switch'];
    }

    public function problems(mixed $value): array
    {
        return is_bool($value) ? [] : ['must be true or false'];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return ['type' => 'boolean'];
    }
}
