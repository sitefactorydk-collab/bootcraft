<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp\OAuth;

/**
 * An app that a user has connected.
 */
final class Connection
{
    /**
     * @param string $client A fingerprint of the id of the app.
     * @param string $access What Access::isValid() accepts.
     */
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly string $client,
        public readonly string $access
    ) {
    }
}
