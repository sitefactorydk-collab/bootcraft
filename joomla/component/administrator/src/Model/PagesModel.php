<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Model;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;

defined('_JEXEC') or die;

/**
 * The page list.
 */
class PagesModel extends ListModel
{
    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] ??= [
            'id', 'a.id',
            'title', 'a.title',
            'published', 'a.published',
            'access', 'a.access', 'access_level',
            'language', 'a.language', 'language_title',
            'modified', 'a.modified',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * @param   string  $ordering   The default column.
     * @param   string  $direction  The default direction.
     */
    protected function populateState($ordering = 'a.title', $direction = 'asc'): void
    {
        parent::populateState($ordering, $direction);
    }

    /**
     * @param   string  $id  A prefix.
     */
    protected function getStoreId($id = ''): string
    {
        foreach (['search', 'published', 'access', 'language'] as $filter) {
            $id .= ':' . $this->getState("filter.$filter");
        }

        return parent::getStoreId($id);
    }

    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $user  = $this->getCurrentUser();
        $query = $db->createQuery();

        // The content is left out, because it can be large.
        $query->select($db->quoteName([
            'a.id', 'a.title', 'a.alias', 'a.published', 'a.access', 'a.language', 'a.publish_up', 'a.publish_down',
            'a.created_by', 'a.modified', 'a.checked_out', 'a.checked_out_time',
        ]))
            ->select([
                $db->quoteName('l.title', 'language_title'),
                $db->quoteName('l.image', 'language_image'),
                $db->quoteName('v.title', 'access_level'),
                $db->quoteName('e.name', 'editor'),
            ])
            ->from($db->quoteName('#__sfpagebuilder_pages', 'a'))
            ->leftJoin($db->quoteName('#__languages', 'l') . ' ON l.lang_code = a.language')
            ->leftJoin($db->quoteName('#__viewlevels', 'v') . ' ON v.id = a.access')
            ->leftJoin($db->quoteName('#__users', 'e') . ' ON e.id = a.checked_out');

        if (!$user->authorise('core.admin')) {
            $query->whereIn($db->quoteName('a.access'), $user->getAuthorisedViewLevels());
        }

        $published = $this->getState('filter.published');

        if (is_numeric($published)) {
            $published = (int) $published;
            $query->where($db->quoteName('a.published') . ' = :published')
                ->bind(':published', $published, ParameterType::INTEGER);
        } elseif ($published !== '*') {
            $query->where($db->quoteName('a.published') . ' IN (0, 1)');
        }

        if ($access = (int) $this->getState('filter.access')) {
            $query->where($db->quoteName('a.access') . ' = :access')
                ->bind(':access', $access, ParameterType::INTEGER);
        }

        if ($language = (string) $this->getState('filter.language')) {
            $query->where($db->quoteName('a.language') . ' = :language')
                ->bind(':language', $language);
        }

        $search = trim((string) $this->getState('filter.search'));

        if (stripos($search, 'id:') === 0) {
            $id = (int) substr($search, 3);
            $query->where($db->quoteName('a.id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);
        } elseif ($search !== '') {
            $search = '%' . str_replace(' ', '%', $search) . '%';
            $query->extendWhere(
                'AND',
                [$db->quoteName('a.title') . ' LIKE :title', $db->quoteName('a.alias') . ' LIKE :alias'],
                'OR'
            )
                ->bind([':title', ':alias'], $search);
        }

        // populateState() only accepts the columns listed in the constructor.
        $column    = $db->escape($this->getState('list.ordering', 'a.title'));
        $direction = strtoupper((string) $this->getState('list.direction')) === 'DESC' ? 'DESC' : 'ASC';

        return $query->order($db->quoteName($column) . " $direction");
    }
}
