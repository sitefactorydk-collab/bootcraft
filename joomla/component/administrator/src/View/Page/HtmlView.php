<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\View\Page;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Sitefactory\SFPageBuilder\Administrator\Model\PageModel;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Site\Helper\RouteHelper;

defined('_JEXEC') or die;

/**
 * The settings and content of one page.
 */
class HtmlView extends BaseHtmlView
{
    // Joomla's edit layouts read these.
    public Form $form;

    public object $item;

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        /** @var PageModel $model */
        $model = $this->getModel();
        $model->setUseExceptions(true);

        $this->item = $model->getItem();
        $this->form = $model->getForm();
        $this->form->addControlField('task');

        $this->addWarnings($model);
        $this->addToolbar($model);

        parent::display($tpl);
    }

    private function addWarnings(PageModel $model): void
    {
        if (empty($this->item->content)) {
            return;
        }

        $app = Factory::getApplication();

        try {
            $missing = $model->readContent($this->item->content)->unavailableTypes();
        } catch (InvalidPage) {
            $app->enqueueMessage(Text::_('COM_SFPAGEBUILDER_WARNING_CONTENT_DAMAGED'), 'error');

            return;
        }

        if ($missing !== []) {
            $app->enqueueMessage(
                Text::sprintf('COM_SFPAGEBUILDER_WARNING_MISSING_ELEMENTS', $this->escape(implode(', ', $missing))),
                'warning'
            );
        }
    }

    private function addToolbar(PageModel $model): void
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $id         = (int) $this->item->id;
        $checkedOut = $this->item->checked_out && $this->item->checked_out != $this->getCurrentUser()->id;
        $canCreate  = ContentHelper::getActions('com_sfpagebuilder')->get('core.create');
        $toolbar    = $this->getDocument()->getToolbar();

        ToolbarHelper::title(
            Text::_($id ? 'COM_SFPAGEBUILDER_PAGE_EDIT_TITLE' : 'COM_SFPAGEBUILDER_PAGE_NEW_TITLE'),
            'file-alt'
        );

        if (!$checkedOut && ($id ? $model->canEdit($id) : $canCreate)) {
            $toolbar->apply('page.apply');

            $group = $toolbar->dropdownButton('save-group')->getChildToolbar();
            $group->save('page.save');

            if ($canCreate) {
                $group->save2new('page.save2new');
            }
        }

        $toolbar->cancel('page.cancel', $id ? 'JTOOLBAR_CLOSE' : 'JTOOLBAR_CANCEL');

        if ($id && (int) $this->item->published === 1) {
            $url = RouteHelper::getPageRoute("$id:{$this->item->alias}", $this->item->language);
            $toolbar->preview(Route::link('site', $url, false), 'JGLOBAL_PREVIEW', true);
        }
    }
}
