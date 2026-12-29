<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

use Sitefactory\SFPageBuilder\Elements\SafeUrl;
use Sitefactory\SFPageBuilder\Elements\Shape;

/**
 * An address, and whether it opens in a new tab. An empty address means no link.
 */
final class LinkType implements SettingType
{
    public function controls(): array
    {
        return ['link'];
    }

    public function problems(mixed $value): array
    {
        if (!Shape::isObject($value) || !isset($value['url']) || array_diff_key($value, ['url' => 1, 'newTab' => 1])) {
            return ['must be an object with "url" and, if needed, "newTab"'];
        }

        $problems = [];

        if (!is_string($value['url']) || !SafeUrl::isSafe($value['url'])) {
            $problems[] = '"url" must be an http, https, mailto or tel address, or an address on the same site,'
                . ' without spaces and with at most ' . SafeUrl::MAX_LENGTH . ' characters';
        }

        if (array_key_exists('newTab', $value) && !is_bool($value['newTab'])) {
            $problems[] = '"newTab" must be true or false';
        }

        return $problems;
    }

    public function normalise(mixed $value): mixed
    {
        return ['url' => $value['url'], 'newTab' => $value['newTab'] ?? false];
    }

    public function jsonSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'url' => [
                    'type'        => 'string',
                    'description' => 'The address. Empty for no link.',
                    'maxLength'   => SafeUrl::MAX_LENGTH,
                    'pattern'     => SafeUrl::PATTERN,
                ],
                'newTab' => [
                    'type'        => 'boolean',
                    'description' => 'Whether the link opens in a new tab.',
                    'default'     => false,
                ],
            ],
            'required'             => ['url'],
            'additionalProperties' => false,
        ];
    }
}
