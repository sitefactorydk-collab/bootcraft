<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Site\Model;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Model\ItemModel;
use Joomla\Database\ParameterType;

defined('_JEXEC') or die;

/**
 * Loads one page for a visitor.
 */
class PageModel extends ItemModel
{
    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    /** @var array<int, object> */
    private array $pages = [];

    protected function populateState(): void
    {
        $this->setState('page.id', Factory::getApplication()->getInput()->getInt('id', 0));
    }

    /**
     * Unpublished pages are only found by users who may edit them. The view checks the access level.
     *
     * @param   int|null  $pk  The id. By default, the one in the address.
     *
     * @throws  ResourceNotFound
     */
    public function getItem($pk = null): object
    {
        $id   = (int) ($pk ?: $this->getState('page.id'));
        $page = $this->pages[$id] ??= $this->load($id);

        if (!$this->isPublished($page) && !$this->canEdit($page)) {
            throw new ResourceNotFound(Text::_('COM_SFPAGEBUILDER_ERROR_PAGE_NOT_FOUND'), 404);
        }

        return $page;
    }

    private function load(int $id): object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName([
                'id', 'title', 'alias', 'content', 'published', 'access', 'language', 'metadesc', 'robots',
                'publish_up', 'publish_down', 'created_by',
            ]))
            ->from($db->quoteName('#__sfpagebuilder_pages'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject()
            ?? throw new ResourceNotFound(Text::_('COM_SFPAGEBUILDER_ERROR_PAGE_NOT_FOUND'), 404);
    }

    private function isPublished(object $page): bool
    {
        $now = Factory::getDate()->toSql();

        return (int) $page->published === 1
            && ($page->publish_up === null || $page->publish_up <= $now)
            && ($page->publish_down === null || $page->publish_down > $now);
    }

    private function canEdit(object $page): bool
    {
        $user  = $this->getCurrentUser();
        $asset = 'com_sfpagebuilder.page.' . (int) $page->id;

        return (int) $page->published !== -2 && !$user->guest && (
            $user->authorise('core.edit', $asset)
            || ($user->authorise('core.edit.own', $asset) && (int) $page->created_by === (int) $user->id)
        );
    }
}
