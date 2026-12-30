<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

/**
 * HTML that visitors get exactly as it is, with scripts. Only our own elements can have it, and PageReader refuses new
 * or changed elements with it unless the CMS says that the user has the permission.
 */
final class HtmlType implements SettingType
{
    public function __construct(private readonly int $maxLength)
    {
    }

    public function controls(): array
    {
        return ['html'];
    }

    public function problems(mixed $value): array
    {
        if (!is_string($value)) {
            return ['must be a text'];
        }

        // Counts characters, not bytes. The result is false for invalid UTF-8.
        $length = preg_match_all('/./us', $value);

        if ($length === false) {
            return ['must be valid UTF-8'];
        }

        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)) {
            return ['must not contain control characters'];
        }

        return $length > $this->maxLength ? ["must not be longer than $this->maxLength characters"] : [];
    }

    /**
     * Browsers read every kind of line break as the same one. With only one kind, a text field does not change it.
     */
    public function normalise(mixed $value): mixed
    {
        return str_replace(["\r\n", "\r"], "\n", $value);
    }

    public function jsonSchema(): array
    {
        return ['type' => 'string', 'maxLength' => $this->maxLength, 'contentMediaType' => 'text/html'];
    }
}
