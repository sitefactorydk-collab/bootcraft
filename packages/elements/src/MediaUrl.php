<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * Decides which addresses may be used for images, videos and other files that a page loads by itself.
 */
final class MediaUrl
{
    /** http, https, or an address without a scheme. For everything else, the same rules as in SafeUrl. */
    public const PATTERN = '^(?:[hH][tT][tT][pP][sS]?:|(?![a-zA-Z][a-zA-Z0-9+.-]*:))[^\x00-\x20\x7f\\\\]*$';

    /** Only files of the website itself, so that nobody else learns who visits the page. */
    public const SAME_SITE = '^(?!//|[a-zA-Z][a-zA-Z0-9+.-]*:)[^\x00-\x20\x7f\\\\]*$';

    public static function isSafe(string $address, bool $sameSite = false): bool
    {
        return strlen($address) <= SafeUrl::MAX_LENGTH
            && preg_match('~' . ($sameSite ? self::SAME_SITE : self::PATTERN) . '~D', $address) === 1;
    }

    /**
     * What is wrong with an address, for people and for assistants.
     */
    public static function problem(bool $sameSite): string
    {
        return ($sameSite
            ? 'must be the address of a file on the same site, such as images/file.jpg,'
            : 'must be an http or https address, or one on the same site, such as images/photo.jpg,')
            . ' without spaces and with at most ' . SafeUrl::MAX_LENGTH . ' characters';
    }

    /**
     * The address inside url("…"). Nothing in it can end the text, the declaration or the style tag. For the server
     * that gets the address, it means the same.
     */
    public static function css(string $address): string
    {
        return strtr($address, [
            '"' => '%22', "'" => '%27', '(' => '%28', ')' => '%29', '<' => '%3C', '>' => '%3E',
        ]);
    }
}
