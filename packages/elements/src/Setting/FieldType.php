<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements\Setting;

/**
 * The name of a custom field that the CMS keeps for the content around the element, such as "opening-hours", or empty
 * for none. Only our own elements can have it. Whether the field exists is not checked, because it can be deleted at
 * any time. Visitors then see nothing.
 */
final class FieldType implements SettingType
{
    private const MAX_LENGTH = 255;

    public function controls(): array
    {
        return ['field'];
    }

    public function problems(mixed $value): array
    {
        return is_string($value) && preg_match('/^[\p{L}\p{N}_-]{0,' . self::MAX_LENGTH . '}$/Du', $value) === 1
            ? []
            : ['must be the name of a custom field, such as opening-hours, or empty'];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return [
            'type'        => 'string',
            'maxLength'   => self::MAX_LENGTH,
            'description' => 'The name of the field, not its title. Empty for none.',
        ];
    }
}
