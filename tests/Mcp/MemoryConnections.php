<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Mcp;

use Sitefactory\SFPageBuilder\Mcp\OAuth\Connection;
use Sitefactory\SFPageBuilder\Mcp\OAuth\Connections;
use Sitefactory\SFPageBuilder\Mcp\OAuth\Key;

/**
 * Connections that exist only during a test.
 */
final class MemoryConnections implements Connections
{
    /** @var array<int, Connection> */
    public array $connections = [];

    /** @var array<string, Key> */
    public array $keys = [];

    private int $last = 0;

    public function add(int $userId, string $client, string $name, string $host, string $access, int $now): Connection
    {
        return $this->connections[++$this->last] = new Connection($this->last, $userId, $client, $access);
    }

    public function remove(int $id): void
    {
        unset($this->connections[$id]);
        $this->keys = array_filter($this->keys, static fn (Key $key): bool => $key->connection->id !== $id);
    }

    public function addKey(string $fingerprint, Key $key): void
    {
        $this->keys[$fingerprint] = $key;
    }

    public function findKey(string $kind, string $fingerprint): ?Key
    {
        $key = $this->keys[$fingerprint] ?? null;

        return $key?->kind === $kind ? $key : null;
    }

    public function useKey(string $fingerprint, int $now): bool
    {
        $key = $this->keys[$fingerprint];

        if ($key->used !== null) {
            return false;
        }

        $this->keys[$fingerprint] = new Key($key->kind, $key->connection, $key->expires, $now, $key->proof);

        return true;
    }

    public function touch(int $id, int $now): void
    {
    }

    public function cleanUp(int $now): void
    {
        $this->keys = array_filter($this->keys, static fn (Key $key): bool => $key->expires > $now);
    }
}
