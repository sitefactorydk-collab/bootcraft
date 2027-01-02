<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Page;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\ContentHistory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

defined('_JEXEC') or die;

/**
 * Earlier versions of the content of pages, articles, modules, headers and footers, in Joomla's own history table.
 *
 * Joomla's way to restore them is not used: in Joomla 5.4, it writes into the table without PageModel, so nothing would
 * check the content, and it would also bring back the status and the access level.
 */
final class PageHistory
{
    public const DEFAULT_LIMIT = 50;

    /** No list gets longer than this, even if all versions are kept. */
    private const SHOWN = 200;

    private const TABLE = '#__history';

    /**
     * @param   string  $kind  "page", "article", "module" or "part".
     */
    public function __construct(private readonly DatabaseInterface $db, private readonly string $kind = 'page')
    {
    }

    public static function isOn(): bool
    {
        return (bool) ComponentHelper::getParams('com_bootcraft')->get('save_history', 1);
    }

    /**
     * Adds a version, unless it is the same as the newest one.
     *
     * @param   string       $date  When it was saved, as in the database.
     * @param   string|null  $text  For articles, the fingerprint of the text that belongs to it.
     */
    public function add(
        int $pageId,
        string $title,
        string $content,
        int $userId,
        string $date,
        ?string $text = null
    ): void {
        $hash = sha1($content);

        if (!self::isOn() || ($this->newest($pageId)->sha1_hash ?? null) === $hash) {
            return;
        }

        $version = new ContentHistory($this->db);
        // Joomla would set the user and the date to those of now if this was not set.
        $version->keep_forever   = 0;
        $version->item_id        = $this->item($pageId);
        $version->version_note   = '';
        $version->save_date      = $date;
        $version->editor_user_id = $userId;
        $version->sha1_hash      = $hash;
        $version->version_data   = json_encode(
            ['id' => $pageId, 'title' => $title] + ($text === null ? [] : ['text' => $text]) + ['content' => $content],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
        $version->store();

        $limit = (int) ComponentHelper::getParams('com_bootcraft')->get('history_limit', self::DEFAULT_LIMIT);

        if ($limit > 0) {
            $this->deleteOldest($pageId, $limit);
        }
    }

    /**
     * Joomla's own method only looks at the date. Of two versions in the same second, it could delete the newer one.
     */
    private function deleteOldest(int $pageId, int $limit): void
    {
        $db    = $this->db;
        $item  = $this->item($pageId);
        $query = $db->createQuery()
            ->select($db->quoteName('version_id'))
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('item_id') . ' = :item')
            ->where($db->quoteName('keep_forever') . ' = 0')
            ->order($db->quoteName('save_date') . ' DESC, ' . $db->quoteName('version_id') . ' DESC')
            ->bind(':item', $item);
        // Usually, it is one. After the limit was made smaller, the rest follows with the next versions.
        $old = $db->setQuery($query, $limit, 1000)->loadColumn();

        if ($old !== []) {
            $query = $db->createQuery()
                ->delete($db->quoteName(self::TABLE))
                ->whereIn($db->quoteName('version_id'), $old);
            $db->setQuery($query)->execute();
        }
    }

    /**
     * The newest first.
     *
     * @return  list<array{id: string, date: string, by: string, hash: string}>
     */
    public function all(int $pageId): array
    {
        $db    = $this->db;
        $item  = $this->item($pageId);
        $query = $db->createQuery()
            ->select($db->quoteName(['h.version_id', 'h.save_date', 'h.sha1_hash', 'u.name']))
            ->from($db->quoteName(self::TABLE, 'h'))
            ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = '
                . $db->quoteName('h.editor_user_id'))
            ->where($db->quoteName('h.item_id') . ' = :item')
            ->order($db->quoteName('h.save_date') . ' DESC, ' . $db->quoteName('h.version_id') . ' DESC')
            ->bind(':item', $item);

        return array_map(static fn (object $row): array => [
            'id'   => (string) $row->version_id,
            'date' => Factory::getDate($row->save_date)->toISO8601(),
            'by'   => (string) $row->name,
            'hash' => $row->sha1_hash,
        ], $db->setQuery($query, 0, self::SHOWN)->loadObjectList());
    }

    /**
     * The content of one version, or null if this page has no such version.
     */
    public function content(int $pageId, int $versionId): ?string
    {
        $db    = $this->db;
        $item  = $this->item($pageId);
        $query = $db->createQuery()
            ->select($db->quoteName('version_data'))
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('version_id') . ' = :id')
            ->where($db->quoteName('item_id') . ' = :item')
            ->bind(':id', $versionId, ParameterType::INTEGER)
            ->bind(':item', $item);
        $data = json_decode((string) $db->setQuery($query)->loadResult(), true);

        return is_string($data['content'] ?? null) ? $data['content'] : null;
    }

    /**
     * The newest content that belongs to a text, or null if there is none.
     *
     * @param   string  $text  Its fingerprint.
     */
    public function contentFor(int $pageId, string $text): ?string
    {
        $db    = $this->db;
        $item  = $this->item($pageId);
        // Quotes inside the title or the content are escaped, so this is only found where it belongs.
        $like  = '%,"text":"' . $text . '",%';
        $query = $db->createQuery()
            ->select($db->quoteName('version_data'))
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('item_id') . ' = :item')
            ->where($db->quoteName('version_data') . ' LIKE :text')
            ->order($db->quoteName('save_date') . ' DESC, ' . $db->quoteName('version_id') . ' DESC')
            ->bind(':item', $item)
            ->bind(':text', $like);
        $data = json_decode((string) $db->setQuery($query, 0, 1)->loadResult(), true);

        return is_string($data['content'] ?? null) && ($data['text'] ?? '') === $text ? $data['content'] : null;
    }

    public function newest(int $pageId): ?object
    {
        $db    = $this->db;
        $item  = $this->item($pageId);
        $query = $db->createQuery()
            ->select($db->quoteName(['sha1_hash', 'editor_user_id', 'save_date']))
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('item_id') . ' = :item')
            ->order($db->quoteName('save_date') . ' DESC, ' . $db->quoteName('version_id') . ' DESC')
            ->bind(':item', $item);

        return $db->setQuery($query, 0, 1)->loadObject();
    }

    /**
     * Deletes all versions of a page.
     */
    public function forget(int $pageId): void
    {
        $db    = $this->db;
        $item  = $this->item($pageId);
        $query = $db->createQuery()
            ->delete($db->quoteName(self::TABLE))
            ->where($db->quoteName('item_id') . ' = :item')
            ->bind(':item', $item);
        $db->setQuery($query)->execute();
    }

    private function item(int $pageId): string
    {
        return "com_bootcraft.$this->kind.$pageId";
    }
}
