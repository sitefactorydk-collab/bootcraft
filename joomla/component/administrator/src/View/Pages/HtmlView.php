<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\View\Pages;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Registry\Registry;
use Sitefactory\Bootcraft\Administrator\Element\ElementRepository;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Helper\AssociationsHelper;
use Sitefactory\Bootcraft\Administrator\Model\PagesModel;
use Sitefactory\Bootcraft\Administrator\Model\PartModel;

defined('_JEXEC') or die;

/**
 * The page list.
 */
class HtmlView extends BaseHtmlView
{
    /** @var object[] */
    protected array $items = [];

    protected Pagination $pagination;

    /** @var Registry */
    protected $state;

    // Joomla's search tools read these two.
    public ?Form $filterForm = null;

    /** @var array<string, mixed> */
    public array $activeFilters = [];

    /** @var array<int, array<string, int>>|null Page => language => translation. Null if the website does not use them. */
    protected ?array $translations = null;

    private bool $isEmptyState = false;

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        /** @var PagesModel $model */
        $model = $this->getModel();
        $model->setUseExceptions(true);

        $this->items         = $model->getItems();
        $this->pagination    = $model->getPagination();
        $this->state         = $model->getState();
        $this->filterForm    = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();
        $this->isEmptyState  = $this->items === [] && $model->getIsEmptyState();

        $this->filterForm->addControlField('task')->addControlField('boxchecked', '0');

        if (!Multilanguage::isEnabled()) {
            unset($this->activeFilters['language']);
            $this->filterForm->removeField('language', 'filter');
        }

        if (Associations::isEnabled()) {
            $this->translations = AssociationsHelper::ofPages(array_map('intval', array_column($this->items, 'id')));
        }

        if ($this->isEmptyState) {
            $this->setLayout('emptystate');
        }

        $this->addToolbar();
        $this->addWarnings();

        parent::display($tpl);
    }

    /**
     * Tells those who can do something about it which add-ons have mistakes.
     */
    private function addWarnings(): void
    {
        if (!$this->getCurrentUser()->authorise('core.manage', 'com_plugins')) {
            return;
        }

        $app = Factory::getApplication();
        /** @var BootcraftComponent $component */
        $component = $app->bootComponent('com_bootcraft');

        foreach ($component->getAddOns()->getProblems() as $problem) {
            $app->enqueueMessage($this->escape($problem), 'warning');
        }
    }

    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_BOOTCRAFT_PAGES_TITLE'), 'file-alt');

        $actions = ContentHelper::getActions('com_bootcraft');
        $toolbar = $this->getDocument()->getToolbar();
        $isTrash = $this->state->get('filter.published') == -2;

        if ($actions->get('core.create')) {
            $toolbar->addNew('page.add');
        }

        if (!$this->isEmptyState && $actions->get('core.edit.state')) {
            $status = $toolbar->dropdownButton('status-group', 'JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('icon-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true)
                ->getChildToolbar();

            $status->publish('pages.publish')->listCheck(true);
            $status->unpublish('pages.unpublish')->listCheck(true);

            if ($this->getCurrentUser()->authorise('core.manage', 'com_checkin')) {
                $status->checkin('pages.checkin')->listCheck(true);
            }

            if (!$isTrash) {
                $status->trash('pages.trash')->listCheck(true);
            }
        }

        if (!$this->isEmptyState && $isTrash && $actions->get('core.delete')) {
            $toolbar->delete('pages.delete', 'JTOOLBAR_DELETE_FROM_TRASH')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        if (!$this->isEmptyState) {
            $toolbar->standardButton('export', 'COM_BOOTCRAFT_TRANSFER_EXPORT', 'transfer.choose')
                ->icon('icon-download')
                ->listCheck(true);
        }

        $toolbar->linkButton('transfer', 'COM_BOOTCRAFT_TRANSFER')
            ->url(Route::_('index.php?option=com_bootcraft&view=transfer'))
            ->icon('icon-upload');

        if (PartModel::admits($this->getCurrentUser())) {
            $toolbar->linkButton('parts', 'COM_BOOTCRAFT_PARTS')
                ->url(Route::_('index.php?option=com_bootcraft&view=parts'))
                ->icon('icon-window-maximize');
        }

        if (ElementRepository::admits($this->getCurrentUser())) {
            $toolbar->linkButton('elements', 'COM_BOOTCRAFT_ELEMENTS')
                ->url(Route::_('index.php?option=com_bootcraft&view=elements'))
                ->icon('icon-cubes');
        }

        if ($this->getCurrentUser()->authorise('ai.connect', 'com_bootcraft')) {
            $toolbar->linkButton('ai', 'COM_BOOTCRAFT_AI_TITLE')
                ->url(Route::_('index.php?option=com_bootcraft&view=ai'))
                ->icon('icon-plug');
        }

        if ($actions->get('core.admin') || $actions->get('core.options')) {
            $toolbar->preferences('com_bootcraft');
        }
    }
}
