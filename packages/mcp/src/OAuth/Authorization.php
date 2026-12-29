<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp\OAuth;

/**
 * A checked request of an app to connect. The user still has to agree.
 */
final class Authorization
{
    public function __construct(
        public readonly Client $client,
        public readonly string $redirectUri,
        public readonly string $challenge,
        public readonly string $state
    ) {
    }

    /**
     * Where the answer goes. The user must see this, because the name of an app can be made up.
     */
    public function host(): string
    {
        return (string) parse_url($this->redirectUri, PHP_URL_HOST);
    }

    /**
     * Any program on the user's computer can receive this answer, so there is no way to know which one it is.
     */
    public function isLocal(): bool
    {
        return Client::isLocal($this->redirectUri);
    }
}
