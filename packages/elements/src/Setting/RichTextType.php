<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

use Sitefactory\SFPageBuilder\Elements\RichText;

/**
 * Formatted text as simple HTML.
 */
final class RichTextType implements SettingType
{
    public function __construct(private readonly int $maxLength)
    {
    }

    public function controls(): array
    {
        return ['richText'];
    }

    public function problems(mixed $value): array
    {
        if (!is_string($value)) {
            return ['must be a text'];
        }

        $length = preg_match_all('/./us', $value);

        if ($length === false) {
            return ['must be valid UTF-8'];
        }

        if ($length > $this->maxLength) {
            return ["must not be longer than $this->maxLength characters"];
        }

        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)) {
            return ['must not contain control characters'];
        }

        return RichText::problems($value);
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return [
            'type'             => 'string',
            'maxLength'        => $this->maxLength,
            'contentMediaType' => 'text/html',
            'description'      => 'Allowed tags: ' . implode(', ', array_keys(RichText::ALLOWED))
                . '. Allowed attributes: href and target="_blank" on a, start on ol.',
        ];
    }
}
