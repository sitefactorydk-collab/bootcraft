<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

use Sitefactory\SFPageBuilder\Elements\Icons;

/**
 * The name of an icon, such as "telephone", or empty for none.
 */
final class IconType implements SettingType
{
    public function controls(): array
    {
        return ['icon'];
    }

    public function problems(mixed $value): array
    {
        return is_string($value) && ($value === '' || isset(Icons::all()[$value]))
            ? []
            : ['must be the name of an icon, such as telephone, or empty'];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return ['type' => 'string', 'enum' => ['', ...array_keys(Icons::all())], 'description' => 'Empty for none.'];
    }
}
