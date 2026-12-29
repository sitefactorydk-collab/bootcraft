<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Model;

use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\ParameterType;
use Sitefactory\SFPageBuilder\Administrator\Ai\ConnectionStore;

defined('_JEXEC') or die;

/**
 * The AI apps that are connected. Users see their own, and administrators of the component see all.
 */
class AiModel extends BaseDatabaseModel
{
    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    /**
     * @return object[]
     */
    public function getConnections(): array
    {
        (new ConnectionStore($this->getDatabase()))->cleanUp(time());

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName([
                'c.id', 'c.user_id', 'c.name', 'c.host', 'c.access', 'c.created', 'c.last_used',
            ]))
            ->select($db->quoteName('u.name', 'user'))
            ->from($db->quoteName('#__sfpagebuilder_connections', 'c'))
            ->leftJoin($db->quoteName('#__users', 'u') . ' ON u.id = c.user_id')
            ->order($db->quoteName('c.created') . ' DESC');

        if (!$this->seesAll()) {
            $userId = (int) $this->getCurrentUser()->id;
            $query->where($db->quoteName('c.user_id') . ' = :user')->bind(':user', $userId, ParameterType::INTEGER);
        }

        return $db->setQuery($query)->loadObjectList();
    }

    public function seesAll(): bool
    {
        return $this->getCurrentUser()->authorise('core.admin', $this->option);
    }

    /**
     * @return  bool  False if the user has no such connection.
     */
    public function withdraw(int $id): bool
    {
        foreach ($this->getConnections() as $connection) {
            if ((int) $connection->id === $id) {
                (new ConnectionStore($this->getDatabase()))->remove($id);

                return true;
            }
        }

        return false;
    }
}
