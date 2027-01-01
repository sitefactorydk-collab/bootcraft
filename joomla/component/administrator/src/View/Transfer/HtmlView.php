<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\View\Transfer;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Utility\Utility;
use Joomla\Utilities\ArrayHelper;
use Sitefactory\Bootcraft\Administrator\Model\LibraryModel;
use Sitefactory\Bootcraft\Administrator\Model\TransferModel;
use Sitefactory\Bootcraft\Administrator\Transfer\Export;
use Sitefactory\Bootcraft\Mcp\Refused;

defined('_JEXEC') or die;

/**
 * Export and import of pages and saved sections.
 */
class HtmlView extends BaseHtmlView
{
    /** @var int[] The pages that were chosen in the list. */
    protected array $pages = [];

    /** What these pages need, or null if there are none, or if they cannot be exported. */
    protected ?Export $export = null;

    /** Why not. It is not escaped. */
    protected string $problem = '';

    /** @var list<array{id: string, title: string, date: string, by: string, mayDelete: bool}> */
    protected array $sections = [];

    protected bool $mayImport = false;

    protected bool $isPossible = true;

    /** In bytes. */
    protected int $maxUpload = 0;

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        /** @var TransferModel $model */
        $model = $this->getModel();
        /** @var LibraryModel $library */
        $library = Factory::getApplication()->bootComponent('com_bootcraft')->getMVCFactory()
            ->createModel('Library', 'Administrator', ['ignore_request' => true]);

        $chosen = explode(',', Factory::getApplication()->getInput()->getString('pages', ''));

        $this->isPossible = TransferModel::isPossible();
        $this->mayImport  = $model->mayImport();
        $this->sections   = $library->mayUse() ? $library->all() : [];
        $this->maxUpload  = (int) Utility::getMaxUploadSize();
        $this->pages      = array_values(array_unique(array_filter(ArrayHelper::toInteger($chosen))));

        if ($this->pages !== [] && $this->isPossible) {
            try {
                $this->export = $model->collect($this->pages, []);
            } catch (Refused $e) {
                $this->problem = $e->getMessage();
            }
        }

        ToolbarHelper::title(Text::_('COM_BOOTCRAFT') . ': ' . Text::_('COM_BOOTCRAFT_TRANSFER'), 'upload');
        $this->getDocument()->getToolbar()->back('JTOOLBAR_BACK', 'index.php?option=com_bootcraft&view=pages');

        parent::display($tpl);
    }
}
