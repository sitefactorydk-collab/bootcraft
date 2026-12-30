<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp;

/**
 * What a user lets an AI assistant do. Each level includes the ones before it. The permissions of the user in the CMS
 * apply as well, so an assistant can never do more than the user.
 *
 * Making elements is not a level, but an addition to any of them: "pages:draft elements:draft". Otherwise, an assistant
 * that makes elements would also have to be allowed to publish.
 */
final class Access
{
    public const READ = 'pages:read';

    /** Create pages, and change pages that visitors cannot see. */
    public const DRAFT = 'pages:draft';

    /** Publish and unpublish pages, and change published pages. */
    public const PUBLISH = 'pages:publish';

    public const LEVELS = [self::READ, self::DRAFT, self::PUBLISH];

    /** Make elements and change them, as drafts that a user has to approve. */
    public const ELEMENTS = 'elements:draft';

    public const SCOPES = [...self::LEVELS, self::ELEMENTS];

    /**
     * Whether this is a level, with or without the addition.
     */
    public static function isValid(string $granted): bool
    {
        return in_array($granted, [self::level($granted), self::level($granted) . ' ' . self::ELEMENTS], true)
            && in_array(self::level($granted), self::LEVELS, true);
    }

    /**
     * The level without the addition.
     */
    public static function level(string $granted): string
    {
        return explode(' ', $granted)[0];
    }

    public static function allows(string $granted, string $needed): bool
    {
        if ($needed === self::ELEMENTS) {
            return in_array(self::ELEMENTS, explode(' ', $granted), true);
        }

        $level = array_search(self::level($granted), self::LEVELS, true);

        return $level !== false && $level >= array_search($needed, self::LEVELS, true);
    }

    /**
     * The level and everything it includes, and the addition, as OAuth writes it.
     */
    public static function scope(string $granted): string
    {
        return implode(' ', array_filter(
            self::SCOPES,
            static fn (string $scope): bool => self::allows($granted, $scope)
        ));
    }
}
