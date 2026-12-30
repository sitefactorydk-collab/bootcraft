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
 * Making elements and using raw HTML are not levels, but additions to any of them: "pages:draft elements:draft".
 * Otherwise, an assistant that makes elements would also have to be allowed to publish.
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

    /** Add raw HTML to pages and change it. It can hold scripts, so no level includes it. */
    public const HTML = 'pages:html';

    /** In the order in which they are written. */
    public const ADDITIONS = [self::ELEMENTS, self::HTML];

    public const SCOPES = [...self::LEVELS, ...self::ADDITIONS];

    /**
     * Whether this is a level, with or without additions.
     */
    public static function isValid(string $granted): bool
    {
        $additions = array_slice(explode(' ', $granted), 1);

        return in_array(self::level($granted), self::LEVELS, true)
            && $additions === array_values(array_intersect(self::ADDITIONS, $additions));
    }

    /**
     * The level without the additions.
     */
    public static function level(string $granted): string
    {
        return explode(' ', $granted)[0];
    }

    public static function allows(string $granted, string $needed): bool
    {
        if (in_array($needed, self::ADDITIONS, true)) {
            return in_array($needed, explode(' ', $granted), true);
        }

        $level = array_search(self::level($granted), self::LEVELS, true);

        return $level !== false && $level >= array_search($needed, self::LEVELS, true);
    }

    /**
     * The level and everything it includes, and the additions, as OAuth writes it.
     */
    public static function scope(string $granted): string
    {
        return implode(' ', array_filter(
            self::SCOPES,
            static fn (string $scope): bool => self::allows($granted, $scope)
        ));
    }
}
