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
use Sitefactory\SFPageBuilder\Elements\Shape;

/**
 * A video or its captions. The file must be on the website itself, because browsers load it before the visitor has
 * agreed to anything.
 */
final class FileType implements SettingType
{
    public const VIDEO = 'video';

    public const CAPTIONS = 'captions';

    public const ACCEPT = [self::VIDEO, self::CAPTIONS];

    public function __construct(public readonly string $accept)
    {
    }

    public function controls(): array
    {
        return ['file'];
    }

    public function problems(mixed $value): array
    {
        if (!Shape::isObject($value) || !isset($value['src']) || count($value) !== 1) {
            return ['must be an object with "src"'];
        }

        return is_string($value['src']) && MediaUrl::isSafe($value['src'], true)
            ? []
            : ['"src" ' . MediaUrl::problem(true)];
    }

    public function normalise(mixed $value): mixed
    {
        return $value;
    }

    public function jsonSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'src' => [
                    'type'        => 'string',
                    'description' => 'The address of a file on the website itself, such as '
                        . ($this->accept === self::VIDEO ? 'images/film.mp4' : 'images/film.vtt')
                        . '. Empty for none. Only use files that you know exist.',
                    'maxLength'   => SafeUrl::MAX_LENGTH,
                    'pattern'     => MediaUrl::SAME_SITE,
                ],
            ],
            'required'             => ['src'],
            'additionalProperties' => false,
        ];
    }
}
