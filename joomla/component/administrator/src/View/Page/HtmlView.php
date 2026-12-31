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
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Sitefactory\SFPageBuilder\Administrator\AddOn\AddOns;
use Sitefactory\SFPageBuilder\Administrator\Controller\PageController;
use Sitefactory\SFPageBuilder\Administrator\Extension\SFPageBuilderComponent;
use Sitefactory\SFPageBuilder\Administrator\Model\DesignModel;
use Sitefactory\SFPageBuilder\Administrator\Model\LibraryModel;
use Sitefactory\SFPageBuilder\Administrator\Model\PageModel;
use Sitefactory\SFPageBuilder\Elements\EditorSchema;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Elements\Node;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Site\Helper\RouteHelper;
use Sitefactory\SFPageBuilder\Site\Service\SiteLinks;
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
            Factory::getApplication()->redirect(Route::_('index.php?option=com_sfpagebuilder&task=page.add', false));
        }

        $this->setDocumentTitle(Text::sprintf('COM_SFPAGEBUILDER_EDITOR_TITLE', $this->item->title));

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

        $document = $this->getDocument();
        $assets   = $document->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_sfpagebuilder');
        $assets->useStyle('com_sfpagebuilder.editor')->useScript('com_sfpagebuilder.editor')->useScript('keepalive');

        /** @var SFPageBuilderComponent $component */
        $component = Factory::getApplication()->bootComponent('com_sfpagebuilder');
        $site      = Uri::root();
        /** @var DesignModel $design */
        $design = $component->getMVCFactory()->createModel('Design', 'Administrator', ['ignore_request' => true]);
        /** @var LibraryModel $library */
        $library = $component->getMVCFactory()->createModel('Library', 'Administrator', ['ignore_request' => true]);
        $component->getAddOns()->loadLanguages();

        $document->addScriptOptions('com_sfpagebuilder.editor', [
            'id'           => $id,
            'token'        => Session::getFormToken(),
            // What this window shows. Saving fails if somebody else has saved the page since then.
            'revision'     => PageModel::contentRevision((string) $this->item->content),
            'schema'       => (new EditorSchema($component->getElements(), self::translate(...)))->toArray(),
            'design'       => $design->describe() + ['mayChange' => $design->mayChange()],
            'unavailable'  => $unavailable ?? [],
            // Only for the look of the editor. The server checks it on every save.
            'mayUseHtml'   => $model->mayUseHtml(),
            'mayStore'     => $library->mayAdd(),
            'editUrl'      => Route::_(PageController::getEditorUrl($id), false),
            'settingsUrl'  => Route::_("index.php?option=com_sfpagebuilder&task=page.edit&id=$id", false),
            'formUrl'      => Route::_('index.php?option=com_sfpagebuilder', false),
            'canvasUrl'    => $site . 'index.php?option=com_sfpagebuilder&view=canvas&tmpl=component',
            'bootstrapUrl' => $site . 'media/vendor/bootstrap/css/bootstrap.min.css',
            'viewUrl'      => $this->getPublicUrl(),
            'media'        => [
                'root'       => $site,
                // Null if the user may not see the files. Joomla's media manager checks this again.
                'managerUrl' => $this->getCurrentUser()->authorise('core.manage', 'com_media')
                    ? Route::_('index.php?option=com_media&view=media&tmpl=component', false)
                    : null,
                'filesUrl'   => Route::_('index.php?option=com_media&format=json&task=api.files&url=1', false),
            ],
        ]);

        self::addTexts();
    }

    /**
     * Hands every text of the editor to JavaScript.
     */
    private static function addTexts(): void
    {
        $file = JPATH_ADMINISTRATOR . '/components/com_sfpagebuilder/language/en-GB/com_sfpagebuilder.ini';

        foreach (array_keys(LanguageHelper::parseIniFile($file)) as $key) {
            if (str_starts_with($key, 'COM_SFPAGEBUILDER_EDITOR_')) {
                Text::script($key);
            }
        }
    }

    /**
     * Titles in element definitions are English. A language file can translate them: "heading.settings.level.title"
     * becomes COM_SFPAGEBUILDER_ELEMENT_HEADING_SETTINGS_LEVEL_TITLE.
     */
    private static function translate(string $key, string $english): string
    {
        $words = preg_replace(['/(?<=[a-z0-9])(?=[A-Z])/', '/[^A-Za-z0-9]+/'], '_', $key);
        $name  = 'COM_SFPAGEBUILDER_ELEMENT_' . strtoupper((string) $words);

        return Factory::getApplication()->getLanguage()->hasKey($name) ? Text::_($name) : $english;
    }

    private function getPublicUrl(): ?string
    {
        if (!$this->item->id || (int) $this->item->published !== 1) {
            return null;
        }

        $url = RouteHelper::getPageRoute("{$this->item->id}:{$this->item->alias}", $this->item->language);

        return Route::link('site', $url, false);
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
            $app->enqueueMessage(Text::_('COM_SFPAGEBUILDER_WARNING_CONTENT_DAMAGED'), 'error');

            return;
        }

        $missing = $page->unavailableTypes();

        if ($missing !== []) {
            $app->enqueueMessage(
                Text::sprintf('COM_SFPAGEBUILDER_WARNING_MISSING_ELEMENTS', $this->escape(implode(', ', $missing))),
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
                $problems[] = Text::sprintf('COM_SFPAGEBUILDER_ADDON_DOES_NOT_FIT', $node->type, $node->reason);
            }
        }

        /** @var SFPageBuilderComponent $component */
        $component = $app->bootComponent('com_sfpagebuilder');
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
        $canCreate  = ContentHelper::getActions('com_sfpagebuilder')->get('core.create');
        $toolbar    = $this->getDocument()->getToolbar();

        ToolbarHelper::title(
            Text::_($id ? 'COM_SFPAGEBUILDER_PAGE_EDIT_TITLE' : 'COM_SFPAGEBUILDER_PAGE_NEW_TITLE'),
            'file-alt'
        );

        if (!$checkedOut && ($id ? $model->canEdit($id) : $canCreate)) {
            $toolbar->standardButton('build', 'COM_SFPAGEBUILDER_TOOLBAR_BUILD', 'page.build')
                ->icon('icon-pencil-alt')
                ->buttonClass('btn btn-primary')
                ->formValidation(true);
            $toolbar->apply('page.apply');

            $group = $toolbar->dropdownButton('save-group')->getChildToolbar();
            $group->save('page.save');

            if ($canCreate) {
                $group->save2new('page.save2new');
            }
        }

        $toolbar->cancel('page.cancel', $id ? 'JTOOLBAR_CLOSE' : 'JTOOLBAR_CANCEL');

        if (($url = $this->getPublicUrl()) !== null) {
            $toolbar->preview($url, 'JGLOBAL_PREVIEW', true);
        }
    }
}
