<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Field;

use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

/**
 * A list of pages to choose from, with search. The menu item type uses it.
 */
class PageField extends ListField
{
    /**
     * @var string
     */
    protected $type = 'Page';

    /**
     * @var string
     */
    protected $layout = 'joomla.form.field.list-fancy-select';

    /**
     * @return  object[]
     */
    protected function getOptions(): array
    {
        $db    = $this->getDatabase();
        $user  = $this->getCurrentUser();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'title', 'published', 'language']))
            ->from($db->quoteName('#__sfpagebuilder_pages'))
            ->order($db->quoteName(['title', 'id']));

        if (!$user->authorise('core.admin')) {
            $query->whereIn($db->quoteName('access'), $user->getAuthorisedViewLevels());
        }

        $options = parent::getOptions();

        foreach ($db->setQuery($query)->loadObjectList() as $page) {
            $notes = $page->language === '*' ? [] : [$page->language];

            if ((int) $page->published !== 1) {
                // A trashed page is only listed where it is in use.
                if ((int) $page->published === -2 && (string) $page->id !== (string) $this->value) {
                    continue;
                }

                $notes[] = Text::_((int) $page->published === -2 ? 'JTRASHED' : 'JUNPUBLISHED');
            }

            $title     = $page->title . ($notes === [] ? '' : ' (' . implode(', ', $notes) . ')');
            $options[] = HTMLHelper::_('select.option', (string) $page->id, $title);
        }

        return $options;
    }
}
