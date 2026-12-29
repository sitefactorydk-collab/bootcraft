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
 */
final class Access
{
    public const READ = 'pages:read';

    /** Create pages, and change pages that visitors cannot see. */
    public const DRAFT = 'pages:draft';

    /** Publish and unpublish pages, and change published pages. */
    public const PUBLISH = 'pages:publish';

    public const LEVELS = [self::READ, self::DRAFT, self::PUBLISH];

    public static function allows(string $granted, string $needed): bool
    {
        $level = array_search($granted, self::LEVELS, true);

        return $level !== false && $level >= array_search($needed, self::LEVELS, true);
    }

    /**
     * The level and everything it includes, as OAuth writes it.
     */
    public static function scope(string $granted): string
    {
        return implode(' ', array_filter(
            self::LEVELS,
            static fn (string $level): bool => self::allows($granted, $level)
        ));
    }
}
