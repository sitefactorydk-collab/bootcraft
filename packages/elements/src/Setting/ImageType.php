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
 * An image: its address and its size in pixels. With the size, browsers keep the right space free while it loads. 0
 * means that nobody knows it. What the image shows is a text setting of its own, because it depends on the element.
 */
final class ImageType implements SettingType
{
    private const LARGEST = 100_000;

    /**
     * @param bool $sameSite Whether the image must be on the website itself.
     */
    public function __construct(private readonly bool $sameSite = false)
    {
    }

    public function controls(): array
    {
        return ['image'];
    }

    public function problems(mixed $value): array
    {
        $keys = ['src' => 1, 'width' => 1, 'height' => 1];

        if (!Shape::isObject($value) || !isset($value['src']) || array_diff_key($value, $keys) !== []) {
            return ['must be an object with "src" and, if known, "width" and "height"'];
        }

        $problems = [];

        if (!is_string($value['src']) || !MediaUrl::isSafe($value['src'], $this->sameSite)) {
            $problems[] = '"src" ' . MediaUrl::problem($this->sameSite);
        }

        foreach (['width', 'height'] as $side) {
            $size = array_key_exists($side, $value) ? $value[$side] : 0;

            if (!is_int($size) || $size < 0 || $size > self::LARGEST) {
                $problems[] = "\"$side\" must be a whole number from 0 to " . self::LARGEST;
            }
        }

        return $problems;
    }

    public function normalise(mixed $value): mixed
    {
        [$width, $height] = [$value['width'] ?? 0, $value['height'] ?? 0];
        // One of them alone is of no use, and neither is the size of nothing.
        $isKnown = $value['src'] !== '' && $width > 0 && $height > 0;

        return ['src' => $value['src'], 'width' => $isKnown ? $width : 0, 'height' => $isKnown ? $height : 0];
    }

    public function jsonSchema(): array
    {
        $size = static fn (string $side): array => [
            'type'        => 'integer',
            'description' => "The $side of the file in pixels, or 0 if you do not know it. Do not guess.",
            'minimum'     => 0,
            'maximum'     => self::LARGEST,
            'default'     => 0,
        ];

        return [
            'type'                 => 'object',
            'properties'           => [
                'src'    => [
                    'type'        => 'string',
                    'description' => 'The address, such as images/photo.jpg for a file of the website. Empty for no'
                        . ' image. Only use files that you know exist.' . ($this->sameSite
                            ? ' It must be on the website itself.'
                            : ' If it is on another website, visitors contact that one, too.'),
                    'maxLength'   => SafeUrl::MAX_LENGTH,
                    'pattern'     => $this->sameSite ? MediaUrl::SAME_SITE : MediaUrl::PATTERN,
                ],
                'width'  => $size('width'),
                'height' => $size('height'),
            ],
            'required'             => ['src'],
            'additionalProperties' => false,
        ];
    }
}
