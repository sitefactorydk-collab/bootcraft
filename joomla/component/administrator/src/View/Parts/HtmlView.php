<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\View\Parts;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Registry\Registry;
use Sitefactory\Bootcraft\Administrator\Model\PartsModel;
use Sitefactory\Bootcraft\Administrator\Part\PartRules;
use Sitefactory\Bootcraft\Administrator\Part\Parts;

defined('_JEXEC') or die;

/**
 * The list of headers and footers.
 */
class HtmlView extends BaseHtmlView
{
    /** The texts of the buttons. */
    public const ADD = [
        Parts::HEADER => 'COM_BOOTCRAFT_PARTS_NEW_HEADER',
        Parts::FOOTER => 'COM_BOOTCRAFT_PARTS_NEW_FOOTER',
    ];

    /** @var object[] */
    protected array $items = [];

    protected Pagination $pagination;

    /** @var Registry */
    protected $state;

    // Joomla's search tools read these two.
    public ?Form $filterForm = null;

    /** @var array<string, mixed> */
    public array $activeFilters = [];

    private bool $isEmptyState = false;

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        /** @var PartsModel $model */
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

        if ($this->isEmptyState) {
            $this->setLayout('emptystate');
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function addUrl(string $kind): string
    {
        return Route::_("index.php?option=com_bootcraft&task=part.add&kind=$kind");
    }

    /**
     * Says on which pages it appears.
     */
    protected function where(object $item): string
    {
        $count = count(PartRules::menuItems((string) $item->menu_items));

        return match ($item->assignment) {
            PartRules::SELECTED => Text::plural('COM_BOOTCRAFT_PARTS_N_SELECTED', $count),
            PartRules::EXCEPT   => Text::plural('COM_BOOTCRAFT_PARTS_N_EXCEPT', $count),
            default             => Text::_('COM_BOOTCRAFT_PARTS_EVERYWHERE'),
        };
    }

    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_BOOTCRAFT_PARTS_TITLE'), 'window-maximize');

        $toolbar = $this->getDocument()->getToolbar();

        foreach (self::ADD as $kind => $text) {
            $toolbar->linkButton("new-$kind", $text)
                ->url($this->addUrl($kind))
                ->buttonClass('btn btn-success')
                ->icon('icon-plus');
        }

        if (!$this->isEmptyState) {
            $isTrash = $this->state->get('filter.published') == -2;
            $status  = $toolbar->dropdownButton('status-group', 'JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('icon-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true)
                ->getChildToolbar();

            $status->publish('parts.publish')->listCheck(true);
            $status->unpublish('parts.unpublish')->listCheck(true);

            if ($this->getCurrentUser()->authorise('core.manage', 'com_checkin')) {
                $status->checkin('parts.checkin')->listCheck(true);
            }

            if ($isTrash) {
                $toolbar->delete('parts.delete', 'JTOOLBAR_DELETE_FROM_TRASH')
                    ->message('JGLOBAL_CONFIRM_DELETE')
                    ->listCheck(true);
            } else {
                $status->trash('parts.trash')->listCheck(true);
            }
        }

        $toolbar->linkButton('pages', 'COM_BOOTCRAFT_PAGES')
            ->url(Route::_('index.php?option=com_bootcraft&view=pages'))
            ->icon('icon-file-alt');
    }
}
