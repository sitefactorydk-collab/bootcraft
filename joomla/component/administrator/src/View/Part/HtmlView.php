<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\View\Part;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Sitefactory\Bootcraft\Administrator\Controller\PartController;
use Sitefactory\Bootcraft\Administrator\Helper\EditorScreen;
use Sitefactory\Bootcraft\Administrator\Model\PartModel;
use Sitefactory\Bootcraft\Administrator\Part\Parts;
use Sitefactory\Bootcraft\Administrator\Part\Surroundings;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Node;
use Sitefactory\Bootcraft\Elements\Page;

defined('_JEXEC') or die;

/**
 * The settings of one header or footer, and with the layout "builder" the editor for its content.
 */
class HtmlView extends BaseHtmlView
{
    // Joomla's edit layouts read these.
    public Form $form;

    public object $item;

    /** The content for the editor, or null if it is damaged. */
    protected ?string $content = null;

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        /** @var PartModel $model */
        $model = $this->getModel();
        $model->setUseExceptions(true);

        $this->item = $model->getItem();

        if ($this->getLayout() === 'builder') {
            $this->prepareEditor($model);
        } else {
            $this->form = $model->getForm();
            $this->form->addControlField('task');
            $this->addToolbar();
        }

        parent::display($tpl);
    }

    /**
     * The title of the screen.
     */
    protected function title(): string
    {
        $isNew = !$this->item->id;

        return Text::_($this->form->getValue('kind') === Parts::HEADER
            ? ($isNew ? 'COM_BOOTCRAFT_PART_NEW_HEADER' : 'COM_BOOTCRAFT_PART_EDIT_HEADER')
            : ($isNew ? 'COM_BOOTCRAFT_PART_NEW_FOOTER' : 'COM_BOOTCRAFT_PART_EDIT_FOOTER'));
    }

    private function prepareEditor(PartModel $model): void
    {
        $id = (int) $this->item->id;

        if ($id < 1) {
            // Only one that was saved once can be opened. The button in the form takes care of that.
            Factory::getApplication()->redirect(Route::_('index.php?option=com_bootcraft&view=parts', false));
        }

        $this->setDocumentTitle(Text::sprintf('COM_BOOTCRAFT_EDITOR_TITLE', $this->item->title));

        try {
            $isEmpty = Factory::getApplication()->getInput()->getBool('empty');
            $page    = $isEmpty ? new Page([]) : $model->readContent($this->item->content);
        } catch (InvalidPage) {
            // The layout explains it and offers to start again.
            return;
        }

        $this->content = $page->toJson();

        EditorScreen::prepare($this->getDocument(), [
            'kind'        => 'part',
            'id'          => $id,
            // What this window shows. Saving fails if somebody else has saved it since then.
            'revision'    => $model->revisionOf($id),
            'isUnsaved'   => false,
            'unavailable' => array_map(static fn (Node $node): string => $node->id, $page->unavailable()),
            // Only for the look of the editor. The server checks it on every save.
            'mayUseHtml'  => $model->mayUseHtml(),
            'editUrl'     => Route::_(PartController::getEditorUrl($id), false),
            'aroundUrl'   => (new Surroundings(Factory::getApplication()))->address($this->item),
            'settingsUrl' => Route::_("index.php?option=com_bootcraft&task=part.edit&id=$id", false),
            // It is on many pages.
            'viewUrl'     => null,
        ], (string) $this->item->language);
    }

    private function addToolbar(): void
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $id         = (int) $this->item->id;
        $checkedOut = $this->item->checked_out && $this->item->checked_out != $this->getCurrentUser()->id;
        $toolbar    = $this->getDocument()->getToolbar();

        ToolbarHelper::title($this->title(), 'th-large');

        if (!$checkedOut) {
            $toolbar->standardButton('build', 'COM_BOOTCRAFT_PARTS_BUILD', 'part.build')
                ->icon('icon-pencil-alt')
                ->buttonClass('btn btn-primary')
                ->formValidation(true);
            $toolbar->apply('part.apply');
            $toolbar->save('part.save');
        }

        $toolbar->cancel('part.cancel', $id ? 'JTOOLBAR_CLOSE' : 'JTOOLBAR_CANCEL');
    }
}
