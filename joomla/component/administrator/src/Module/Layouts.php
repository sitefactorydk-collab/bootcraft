<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Module;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Sitefactory\Bootcraft\Administrator\Page\PageHistory;

defined('_JEXEC') or die;

/**
 * The layouts of modules. They are not in Joomla's own column for the content of modules, because whoever may edit
 * modules, also through a web service, could then change them without our checks.
 */
final class Layouts
{
    public const MODULE = 'mod_bootcraft';

    private const TABLE = '#__bootcraft_modules';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * @return  object|null  With "content", "modified" and "modified_by", or null if nothing was ever saved.
     */
    public function row(int $moduleId): ?object
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['content', 'modified', 'modified_by']))
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('module_id') . ' = :id')
            ->bind(':id', $moduleId, ParameterType::INTEGER);

        return $this->db->setQuery($query)->loadObject();
    }

    public function save(int $moduleId, string $content, int $userId): void
    {
        $row = (object) [
            'module_id'   => $moduleId,
            'content'     => $content,
            'modified'    => Factory::getDate()->toSql(),
            'modified_by' => $userId,
        ];

        if ($this->row($moduleId) === null) {
            $this->db->insertObject(self::TABLE, $row);
        } else {
            $this->db->updateObject(self::TABLE, $row, 'module_id');
        }
    }

    /**
     * Deletes the layout of a module and all of its versions.
     */
    public function forget(int $moduleId): void
    {
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('module_id') . ' = :id')
            ->bind(':id', $moduleId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();

        (new PageHistory($this->db, 'module'))->forget($moduleId);
    }
}
