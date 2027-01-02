<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\View\Page;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Sitefactory\Bootcraft\Administrator\AddOn\AddOns;
use Sitefactory\Bootcraft\Administrator\Controller\PageController;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Helper\EditorScreen;
use Sitefactory\Bootcraft\Administrator\Model\PageModel;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Node;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Site\Helper\RouteHelper;
use Sitefactory\Bootcraft\Site\Service\SiteAddress;
use Sitefactory\Bootcraft\Site\Service\SiteLinks;
use Throwable;

defined('_JEXEC') or die;

/**
 * The settings of one page, and with the layout "builder" the editor for its content.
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
        /** @var PageModel $model */
        $model = $this->getModel();
        $model->setUseExceptions(true);

        $this->item = $model->getItem();

        if ($this->getLayout() === 'builder') {
            $this->prepareEditor($model);
            parent::display($tpl);

            return;
        }

        $this->form = $model->getForm();
        $this->form->addControlField('task');

        $this->addWarnings($model);
        $this->addToolbar($model);

        parent::display($tpl);
    }

    private function prepareEditor(PageModel $model): void
    {
        $id = (int) $this->item->id;

        if ($id < 1) {
            // Only a page that was saved once can be opened. The button in the form takes care of that.
            Factory::getApplication()->redirect(Route::_('index.php?option=com_bootcraft&task=page.add', false));
        }

        $this->setDocumentTitle(Text::sprintf('COM_BOOTCRAFT_EDITOR_TITLE', $this->item->title));

        if (Factory::getApplication()->getInput()->getBool('empty')) {
            $this->content = (new Page([]))->toJson();
        } else {
            try {
                $page          = $model->readContent($this->item->content);
                $this->content = $page->toJson();
                $unavailable   = array_map(static fn (Node $node): string => $node->id, $page->unavailable());
            } catch (InvalidPage) {
                // The layout explains it and offers to start again.
                return;
            }
        }

        EditorScreen::prepare($this->getDocument(), [
            'kind'        => 'page',
            'id'          => $id,
            // What this window shows. Saving fails if somebody else has saved the page since then.
            'revision'    => PageModel::contentRevision((string) $this->item->content),
            'isUnsaved'   => false,
            'unavailable' => $unavailable ?? [],
            // Only for the look of the editor. The server checks it on every save.
            'mayUseHtml'  => $model->mayUseHtml(),
            'editUrl'     => Route::_(PageController::getEditorUrl($id), false),
            'settingsUrl' => Route::_("index.php?option=com_bootcraft&task=page.edit&id=$id", false),
            'viewUrl'     => $this->getPublicUrl(),
        ]);
    }

    private function getPublicUrl(): ?string
    {
        if (!$this->item->id || (int) $this->item->published !== 1) {
            return null;
        }

        $url = RouteHelper::getPageRoute("{$this->item->id}:{$this->item->alias}", $this->item->language);

        return SiteAddress::of($url);
    }

    private function addWarnings(PageModel $model): void
    {
        if (empty($this->item->content)) {
            return;
        }

        $app = Factory::getApplication();

        try {
            $page = $model->readContent($this->item->content);
        } catch (InvalidPage) {
            $app->enqueueMessage(Text::_('COM_BOOTCRAFT_WARNING_CONTENT_DAMAGED'), 'error');

            return;
        }

        $missing = $page->unavailableTypes();

        if ($missing !== []) {
            $app->enqueueMessage(
                Text::sprintf('COM_BOOTCRAFT_WARNING_MISSING_ELEMENTS', $this->escape(implode(', ', $missing))),
                'warning'
            );
        }

        if (!$this->getCurrentUser()->authorise('core.manage', 'com_plugins')) {
            return;
        }

        // Some mistakes in the PHP of an add-on only show up with the content of this page.
        $problems = [];

        foreach ($page->unavailable() as $node) {
            if ($node->reason !== null) {
                $problems[] = Text::sprintf('COM_BOOTCRAFT_ADDON_DOES_NOT_FIT', $node->type, $node->reason);
            }
        }

        /** @var BootcraftComponent $component */
        $component = $app->bootComponent('com_bootcraft');
        $component->getRenderer(new SiteLinks(), static function (string $type, Throwable $e) use (&$problems): void {
            $problems[] = AddOns::describe($type, $e);
        })->render($page);

        foreach (array_unique($problems) as $problem) {
            $app->enqueueMessage($this->escape($problem), 'warning');
        }
    }

    private function addToolbar(PageModel $model): void
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $id         = (int) $this->item->id;
        $checkedOut = $this->item->checked_out && $this->item->checked_out != $this->getCurrentUser()->id;
        $canCreate  = ContentHelper::getActions('com_bootcraft')->get('core.create');
        $toolbar    = $this->getDocument()->getToolbar();

        ToolbarHelper::title(
            Text::_($id ? 'COM_BOOTCRAFT_PAGE_EDIT_TITLE' : 'COM_BOOTCRAFT_PAGE_NEW_TITLE'),
            'file-alt'
        );

        if (!$checkedOut && ($id ? $model->canEdit($id) : $canCreate)) {
            $toolbar->standardButton('build', 'COM_BOOTCRAFT_TOOLBAR_BUILD', 'page.build')
                ->icon('icon-pencil-alt')
                ->buttonClass('btn btn-primary')
                ->formValidation(true);
            $toolbar->apply('page.apply');

            $group = $toolbar->dropdownButton('save-group')->getChildToolbar();
            $group->save('page.save');

            if ($canCreate) {
                $group->save2new('page.save2new');

                if ($id) {
                    $group->save2copy('page.save2copy');
                }
            }
        }

        $toolbar->cancel('page.cancel', $id ? 'JTOOLBAR_CLOSE' : 'JTOOLBAR_CANCEL');

        if (($url = $this->getPublicUrl()) !== null) {
            $toolbar->preview($url, 'JGLOBAL_PREVIEW', true);
        }
    }
}
