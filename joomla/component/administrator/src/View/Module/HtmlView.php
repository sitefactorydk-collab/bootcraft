<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\View\Module;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Sitefactory\Bootcraft\Administrator\Controller\ModuleController;
use Sitefactory\Bootcraft\Administrator\Helper\EditorScreen;
use Sitefactory\Bootcraft\Administrator\Model\ModuleModel;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Node;
use Sitefactory\Bootcraft\Elements\Page;

defined('_JEXEC') or die;

/**
 * The editor for the content of a module.
 */
class HtmlView extends BaseHtmlView
{
    protected object $module;

    /** The content for the editor, or null if what is stored is damaged. */
    protected ?string $content = null;

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        $input = Factory::getApplication()->getInput();
        /** @var ModuleModel $model */
        $model        = $this->getModel();
        $id           = $input->getInt('id', 0);
        $this->module = $model->module($id);
        $stored       = $model->contentOf($id);

        $this->setDocumentTitle(Text::sprintf('COM_BOOTCRAFT_EDITOR_TITLE', $this->module->title));

        try {
            $page = $stored === '' || $input->getBool('empty') ? new Page([]) : $model->readContent($stored);
        } catch (InvalidPage) {
            // The layout explains it and offers to start again.
            parent::display($tpl);

            return;
        }

        $this->content = $page->toJson();

        EditorScreen::prepare($this->getDocument(), [
            'kind'        => 'module',
            'id'          => $id,
            // What this window shows. Saving fails if somebody else has saved the module since then.
            'revision'    => $model->revisionOf($id),
            'isUnsaved'   => false,
            'unavailable' => array_map(static fn (Node $node): string => $node->id, $page->unavailable()),
            // Only for the look of the editor. The server checks it on every save.
            'mayUseHtml'  => $model->mayUseHtml(),
            'editUrl'     => Route::_(ModuleController::getEditorUrl($id), false),
            'settingsUrl' => $this->settingsUrl(),
            // It can be on many pages or on none.
            'viewUrl'     => null,
        ]);

        parent::display($tpl);
    }

    protected function settingsUrl(): string
    {
        return Route::_('index.php?option=com_modules&task=module.edit&id=' . (int) $this->module->id, false);
    }
}
