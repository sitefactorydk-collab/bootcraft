<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Model;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Sitefactory\Bootcraft\Administrator\Part\Parts;

defined('_JEXEC') or die;

/**
 * The list of headers and footers.
 */
class PartsModel extends ListModel
{
    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] ??= [
            'id', 'a.id',
            'title', 'a.title',
            'published', 'a.published',
            'kind', 'a.kind',
            'position', 'a.position',
            'language', 'a.language', 'language_title',
            'modified', 'a.modified',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * @param   string  $ordering   The default column.
     * @param   string  $direction  The default direction.
     */
    protected function populateState($ordering = 'a.kind', $direction = 'desc'): void
    {
        parent::populateState($ordering, $direction);
    }

    /**
     * @param   string  $id  A prefix.
     */
    protected function getStoreId($id = ''): string
    {
        foreach (['search', 'published', 'kind', 'language'] as $filter) {
            $id .= ':' . $this->getState("filter.$filter");
        }

        return parent::getStoreId($id);
    }

    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            // The content is left out, because it can be large.
            ->select($db->quoteName([
                'a.id', 'a.title', 'a.kind', 'a.position', 'a.published', 'a.language', 'a.assignment', 'a.menu_items',
                'a.modified', 'a.checked_out', 'a.checked_out_time',
            ]))
            ->select([
                $db->quoteName('l.title', 'language_title'),
                $db->quoteName('l.image', 'language_image'),
                $db->quoteName('e.name', 'editor'),
            ])
            ->from($db->quoteName(Parts::TABLE, 'a'))
            ->leftJoin($db->quoteName('#__languages', 'l') . ' ON l.lang_code = a.language')
            ->leftJoin($db->quoteName('#__users', 'e') . ' ON e.id = a.checked_out');

        $published = $this->getState('filter.published');

        if (is_numeric($published)) {
            $published = (int) $published;
            $query->where($db->quoteName('a.published') . ' = :published')
                ->bind(':published', $published, ParameterType::INTEGER);
        } elseif ($published !== '*') {
            $query->where($db->quoteName('a.published') . ' IN (0, 1)');
        }

        if ($kind = (string) $this->getState('filter.kind')) {
            $query->where($db->quoteName('a.kind') . ' = :kind')->bind(':kind', $kind);
        }

        if ($language = (string) $this->getState('filter.language')) {
            $query->where($db->quoteName('a.language') . ' = :language')->bind(':language', $language);
        }

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $search = '%' . str_replace(' ', '%', $search) . '%';
            $query->where($db->quoteName('a.title') . ' LIKE :title')->bind(':title', $search);
        }

        // populateState() only accepts the columns listed in the constructor.
        $column    = $db->escape($this->getState('list.ordering', 'a.kind'));
        $direction = strtoupper((string) $this->getState('list.direction')) === 'ASC' ? 'ASC' : 'DESC';

        return $query->order($db->quoteName($column) . " $direction, " . $db->quoteName('a.id') . ' ASC');
    }
}
