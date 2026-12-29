<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp\OAuth;

/**
 * Where the CMS keeps connections and their keys. A fingerprint is a SHA-256 hash in hexadecimal.
 */
interface Connections
{
    /**
     * @param string $client A fingerprint of the id of the app.
     */
    public function add(int $userId, string $client, string $name, string $host, string $access, int $now): Connection;

    /**
     * Removes the connection and all its keys.
     */
    public function remove(int $id): void;

    public function addKey(string $fingerprint, Key $key): void;

    public function findKey(string $kind, string $fingerprint): ?Key;

    /**
     * Marks a key as used, in one step, so that of two requests at the same moment only one succeeds.
     *
     * @return bool False if it was used before.
     */
    public function useKey(string $fingerprint, int $now): bool;

    /**
     * Records that the connection was used.
     */
    public function touch(int $id, int $now): void;

    /**
     * Removes expired keys, and connections without any key.
     */
    public function cleanUp(int $now): void;
}
