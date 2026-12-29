<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * Decides which addresses may be used in a link.
 */
final class SafeUrl
{
    /**
     * http, https, mailto and tel, or an address without a scheme. Spaces, control characters and backslashes
     * are refused, because browsers ignore or rewrite them, which can hide a scheme such as javascript.
     *
     * Works in PHP and in JavaScript, because the JSON Schema uses it too.
     */
    public const PATTERN = '^(?:(?:[hH][tT][tT][pP][sS]?|[mM][aA][iI][lL][tT][oO]|[tT][eE][lL]):'
        . '|(?![a-zA-Z][a-zA-Z0-9+.-]*:))[^\x00-\x20\x7f\\\\]*$';

    public const MAX_LENGTH = 2048;

    public static function isSafe(string $url): bool
    {
        return strlen($url) <= self::MAX_LENGTH && preg_match('~' . self::PATTERN . '~D', $url) === 1;
    }
}
