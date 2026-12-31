<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Ai;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Sitefactory\Bootcraft\Mcp\OAuth\Connection;
use Sitefactory\Bootcraft\Mcp\OAuth\Connections;
use Sitefactory\Bootcraft\Mcp\OAuth\Key;

defined('_JEXEC') or die;

/**
 * Keeps the connected AI apps in the database.
 */
final class ConnectionStore implements Connections
{
    private const CONNECTIONS = '#__bootcraft_connections';

    private const KEYS = '#__bootcraft_keys';

    /**
     * A connection belongs to the password that the user had when it was made. With a new password it ends, because
     * people change it when they fear that somebody else knows the old one.
     */
    private const CREDENTIAL = 'CONVERT(SHA2(u.password, 256) USING ascii) COLLATE ascii_bin';

    /** The time of the last use is only written this often. */
    private const TOUCH_INTERVAL = 60;

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    public function add(int $userId, string $client, string $name, string $host, string $access, int $now): Connection
    {
        $row = (object) [
            'user_id' => $userId, 'client' => $client, 'name' => $name, 'host' => $host, 'access' => $access,
            'created' => $now, 'credential' => $this->credential($userId),
        ];
        $this->db->insertObject(self::CONNECTIONS, $row);

        return new Connection((int) $this->db->insertid(), $userId, $client, $access);
    }

    public function remove(int $id): void
    {
        foreach ([self::KEYS => 'connection_id', self::CONNECTIONS => 'id'] as $table => $column) {
            $query = $this->db->createQuery()
                ->delete($this->db->quoteName($table))
                ->where($this->db->quoteName($column) . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);
            $this->db->setQuery($query)->execute();
        }
    }

    public function addKey(string $fingerprint, Key $key): void
    {
        $row = (object) [
            'fingerprint' => $fingerprint, 'connection_id' => $key->connection->id, 'kind' => $key->kind,
            'expires' => $key->expires, 'proof' => $key->proof,
        ];
        $this->db->insertObject(self::KEYS, $row);
    }

    public function findKey(string $kind, string $fingerprint): ?Key
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName([
                'k.expires', 'k.used', 'k.proof', 'c.id', 'c.user_id', 'c.client', 'c.access',
            ]))
            ->from($db->quoteName(self::KEYS, 'k'))
            ->innerJoin($db->quoteName(self::CONNECTIONS, 'c') . ' ON c.id = k.connection_id')
            ->innerJoin($db->quoteName('#__users', 'u') . ' ON u.id = c.user_id AND c.credential = '
                . self::CREDENTIAL)
            ->where($db->quoteName('k.fingerprint') . ' = :fingerprint')
            ->where($db->quoteName('k.kind') . ' = :kind')
            ->bind(':fingerprint', $fingerprint)
            ->bind(':kind', $kind);
        $row   = $db->setQuery($query)->loadObject();

        return $row === null ? null : new Key(
            $kind,
            new Connection((int) $row->id, (int) $row->user_id, $row->client, $row->access),
            (int) $row->expires,
            $row->used === null ? null : (int) $row->used,
            $row->proof
        );
    }

    public function useKey(string $fingerprint, int $now): bool
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->update($db->quoteName(self::KEYS))
            ->set($db->quoteName('used') . ' = :now')
            ->where($db->quoteName('fingerprint') . ' = :fingerprint')
            ->where($db->quoteName('used') . ' IS NULL')
            ->bind(':now', $now, ParameterType::INTEGER)
            ->bind(':fingerprint', $fingerprint);
        $db->setQuery($query)->execute();

        return $db->getAffectedRows() === 1;
    }

    public function touch(int $id, int $now): void
    {
        $db     = $this->db;
        $before = $now - self::TOUCH_INTERVAL;
        $query  = $db->createQuery()
            ->update($db->quoteName(self::CONNECTIONS))
            ->set($db->quoteName('last_used') . ' = :now')
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('last_used') . ' < :before')
            ->bind(':now', $now, ParameterType::INTEGER)
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':before', $before, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    public function cleanUp(int $now): void
    {
        $db    = $this->db;
        $valid = $db->createQuery()
            ->select('1')
            ->from($db->quoteName('#__users', 'u'))
            ->where('u.id = ' . $db->quoteName(self::CONNECTIONS . '.user_id'))
            ->where($db->quoteName(self::CONNECTIONS . '.credential') . ' = ' . self::CREDENTIAL);
        $query = $db->createQuery()
            ->delete($db->quoteName(self::CONNECTIONS))
            ->where("NOT EXISTS ($valid)");
        $db->setQuery($query)->execute();

        $query = $db->createQuery()
            ->delete($db->quoteName(self::KEYS))
            ->where($db->quoteName('connection_id') . ' NOT IN ('
                . $db->createQuery()->select($db->quoteName('id'))->from($db->quoteName(self::CONNECTIONS)) . ')');
        $db->setQuery($query)->execute();

        $query = $db->createQuery()
            ->delete($db->quoteName(self::KEYS))
            ->where($db->quoteName('expires') . ' <= :now')
            ->bind(':now', $now, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        // A connection gets its first key right after it is made, so a new one is left alone.
        $before = $now - 60;
        $keys   = $db->createQuery()->select($db->quoteName('connection_id'))->from($db->quoteName(self::KEYS));
        $query  = $db->createQuery()
            ->delete($db->quoteName(self::CONNECTIONS))
            ->where($db->quoteName('created') . ' < :before')
            ->where($db->quoteName('id') . " NOT IN ($keys)")
            ->bind(':before', $before, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    private function credential(int $userId): string
    {
        $query = $this->db->createQuery()
            ->select(self::CREDENTIAL)
            ->from($this->db->quoteName('#__users', 'u'))
            ->where('u.id = :id')
            ->bind(':id', $userId, ParameterType::INTEGER);

        return (string) $this->db->setQuery($query)->loadResult();
    }
}
