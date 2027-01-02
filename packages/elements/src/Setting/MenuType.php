<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements\Setting;

/**
 * The name of a menu of the CMS, such as "mainmenu", or empty for none. Only our own elements can have it. Whether the
 * menu exists is not checked, because it can be deleted at any time. Visitors then see nothing.
 */
final class MenuType implements SettingType
{
    /** What the CMS accepts as a name, and nothing that means something in HTML. */
    private const NAME = '/^[\p{L}\p{N}_ .-]{0,255}$/Du';

    public function controls(): array
    {
        return ['menu'];
    }

    public function problems(mixed $value): array
    {
        return is_string($value) && preg_match(self::NAME, $value) === 1
            ? []
            : ['must be the name of a menu, such as mainmenu, or empty'];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return [
            'type'        => 'string',
            'maxLength'   => 255,
            'description' => 'The name of the menu in the CMS, not its title. Empty for none.',
        ];
    }
}
