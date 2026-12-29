<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp\OAuth;

/**
 * A stored key. The key itself is not stored, only its fingerprint.
 */
final class Key
{
    /** Handed to the app through the user's browser, and exchanged for the other two. Works once. */
    public const CODE = 'code';

    /** Goes with every request. */
    public const ACCESS = 'access';

    /** Gives a new pair of keys. */
    public const REFRESH = 'refresh';

    /**
     * @param int      $expires Unix time.
     * @param int|null $used    Unix time.
     * @param string   $proof   For a code: what the app must prove that it knows.
     */
    public function __construct(
        public readonly string $kind,
        public readonly Connection $connection,
        public readonly int $expires,
        public readonly ?int $used = null,
        public readonly string $proof = ''
    ) {
    }
}
