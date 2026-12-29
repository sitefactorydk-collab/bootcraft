<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\View\Pages;

use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

defined('_JEXEC') or die;

/**
 * The page list. It is empty until pages can be stored.
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        $this->addToolbar();

        parent::display($tpl);
    }

    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_SFPAGEBUILDER_PAGES_TITLE'), 'file-alt');

        $actions = ContentHelper::getActions('com_sfpagebuilder');

        if ($actions->get('core.admin') || $actions->get('core.options')) {
            $this->getDocument()->getToolbar()->preferences('com_sfpagebuilder');
        }
    }
}
