<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * One line of plain text.
 */
final class TextType implements SettingType
{
    public function __construct(private readonly int $maxLength)
    {
    }

    public function controls(): array
    {
        return ['text'];
    }

    public function problems(mixed $value): array
    {
        if (!is_string($value)) {
            return ['must be a text'];
        }

        if (preg_match('/[\x00-\x1f\x7f]/', $value)) {
            return ['must not contain line breaks or control characters'];
        }

        // Counts characters, not bytes. The result is false for invalid UTF-8.
        $length = preg_match_all('/./us', $value);

        if ($length === false) {
            return ['must be valid UTF-8'];
        }

        return $length > $this->maxLength ? ["must not be longer than $this->maxLength characters"] : [];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return ['type' => 'string', 'maxLength' => $this->maxLength, 'pattern' => '^[^\x00-\x1f\x7f]*$'];
    }
}
