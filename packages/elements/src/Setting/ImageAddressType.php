<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

use Sitefactory\SFPageBuilder\Elements\MediaUrl;
use Sitefactory\SFPageBuilder\Elements\SafeUrl;

/**
 * Only the address of an image, for styles. Their images need no size and no alternative text.
 */
final class ImageAddressType implements SettingType
{
    public function controls(): array
    {
        return ['image'];
    }

    public function problems(mixed $value): array
    {
        return is_string($value) && MediaUrl::isSafe($value) ? [] : [MediaUrl::problem(false)];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return [
            'type'        => 'string',
            'maxLength'   => SafeUrl::MAX_LENGTH,
            'pattern'     => MediaUrl::PATTERN,
            'description' => 'The address, such as images/photo.jpg for a file of the website.'
                . ' Only use files that you know exist.',
        ];
    }
}
