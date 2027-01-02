<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Plugin\System\Extension;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\BeforeCompileHeadEvent;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Event\Model\AfterDeleteEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Event\Model\BeforeBatchEvent;
use Joomla\CMS\Event\Model\NormaliseRequestDataEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Module\AfterCleanModuleListEvent;
use Joomla\CMS\Event\Table\AfterStoreEvent;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Table\Content;
use Joomla\CMS\Table\Module;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use Sitefactory\Bootcraft\Administrator\Article\ArticleFields;
use Sitefactory\Bootcraft\Administrator\Article\Layouts;
use Sitefactory\Bootcraft\Administrator\Article\OpenButton;
use Sitefactory\Bootcraft\Administrator\Controller\ArticleController;
use Sitefactory\Bootcraft\Administrator\Controller\ModuleController;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Model\ArticleModel;
use Sitefactory\Bootcraft\Administrator\Model\ModuleModel;
use Sitefactory\Bootcraft\Administrator\Module\Layouts as ModuleLayouts;
use Sitefactory\Bootcraft\Administrator\Part\Parts;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Site\Service\BootstrapCss;
use Throwable;
use WeakMap;

defined('_JEXEC') or die;

/**
 * Connects Joomla's articles and modules with the component: visitors see the layout of an article instead of its text,
 * and the form for articles has a button for the editor. Copies of articles and modules get the layout, too. It also
 * puts the header and the footer into their positions.
 *
 * Only the page of the article itself is different. Lists, feeds, search and web services read the text, which is a
 * readable copy of the layout. If this plugin or the component is switched off, everybody sees that text.
 *
 * It is a system plugin, because Joomla does not load content plugins for pages from its cache.
 */
final class Bootcraft extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /** The class around every layout. It is also how this plugin recognises one that comes from the cache. */
    private const CONTENT = 'com-bootcraft-page';

    private const MARK = 'com-bootcraft-article';

    /** The layout of an article that is being copied with "Save as Copy". */
    private ?int $copiedFrom = null;

    private bool $isBatchCopy = false;

    /** @var WeakMap<Module, int> Which module was loaded into a table last. */
    private ?WeakMap $loadedModules = null;

    public static function getSubscribedEvents(): array
    {
        return [
            // Before other plugins, so that {loadmodule} and others also work inside a layout.
            'onContentPrepare'              => ['show', Priority::HIGH],
            'onAfterCleanModuleList'        => 'showParts',
            'onBeforeCompileHead'           => 'loadBootstrap',
            'onContentPrepareForm'          => 'prepareForm',
            'onContentNormaliseRequestData' => 'completeCopy',
            'onBeforeRender'                => 'addButton',
            'onContentAfterSave'            => 'afterSave',
            'onContentAfterDelete'          => 'afterDelete',
            'onBeforeBatch'                 => 'beforeBatch',
            'onTableAfterStore'             => 'afterStore',
            'onTableAfterLoad'              => 'afterLoad',
            'onExtensionAfterSave'          => 'afterModuleSave',
            'onExtensionAfterDelete'        => 'afterModuleDelete',
        ];
    }

    /**
     * Shows the layout on the page of an article.
     */
    public function show(Event $event): void
    {
        $app = $this->getApplication();

        if (
            !$event instanceof ContentPrepareEvent
            || $event->getContext() !== ArticleModel::CONTEXT
            || !$app instanceof SiteApplication
            || !self::isOn()
        ) {
            return;
        }

        $article  = $event->getItem();
        $input    = $app->getInput();
        $document = $app->getDocument();

        // Modules with articles use the same context, and the same article may be in one of them.
        if (
            !$document instanceof HtmlDocument
            || $input->getCmd('option') !== 'com_content'
            || $input->getCmd('view') !== 'article'
            || $input->getInt('id') !== (int) ($article->id ?? 0)
            || !isset($article->introtext, $article->fulltext)
            || !($article->params ?? null) instanceof Registry
            // Somebody who may not read the article only sees the intro.
            || !$article->params->get('access-view')
        ) {
            return;
        }

        $content = $this->layouts()->shown($article);

        if ($content === null) {
            return;
        }

        $component = $this->component();

        try {
            $page = $component->getPageReader()->readStored($content);
        } catch (InvalidPage $e) {
            // Visitors get the text instead.
            $text = "The layout of article $article->id cannot be shown: {$e->getMessage()}";
            Log::add($text, Log::ERROR, 'com_bootcraft');

            return;
        }

        $article->text = '<div class="' . self::CONTENT . ' ' . self::MARK . "\">\n"
            . $component->show($page, $document, new ArticleFields($article)) . "\n</div>";
    }

    /**
     * Joomla has just found out which modules are on this page. The header and the footer join them, without a module
     * in the database. See decision 0026.
     */
    public function showParts(AfterCleanModuleListEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app instanceof SiteApplication || !self::isOn()) {
            return;
        }

        try {
            $modules = $event->getModules();

            foreach ((new Parts($this->getDatabase()))->onPage($app) as $part) {
                // In their positions, the header comes before other modules, and the footer after them.
                if ($part->kind === Parts::HEADER) {
                    array_unshift($modules, Parts::asModule($part));
                } else {
                    $modules[] = Parts::asModule($part);
                }
            }

            $event->updateModules($modules);
        } catch (Throwable $e) {
            // While an update runs, the table may be missing. The website must not depend on it.
            Log::add("The header and the footer cannot be shown: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');
        }
    }

    /**
     * Joomla keeps the pages of articles in its cache, but not whether the template brings Bootstrap's CSS. So this
     * looks at every page with a layout, also of a module that stands inside an article.
     */
    public function loadBootstrap(BeforeCompileHeadEvent $event): void
    {
        $document = $event->getDocument();

        if (
            $this->getApplication() instanceof SiteApplication
            && $document instanceof HtmlDocument
            && self::isOn()
            && str_contains((string) $document->getBuffer('component'), self::CONTENT)
        ) {
            BootstrapCss::complete(
                $document,
                (string) ComponentHelper::getParams('com_bootcraft')->get('load_bootstrap', 'auto')
            );
        }
    }

    /**
     * Replaces the text editor while an article has a layout.
     */
    public function prepareForm(PrepareFormEvent $event): void
    {
        $form = $event->getForm();
        $app  = $this->getApplication();
        $id   = $this->articleInForm();

        // Web services may change the text. Visitors then see the text.
        if (
            $form->getName() !== ArticleModel::CONTEXT
            || !($app->isClient('administrator') || $app->isClient('site'))
            || $id < 1
            || !self::isOn()
            || !$this->hasLayout($id)
        ) {
            return;
        }

        $this->loadTexts();
        FormHelper::addFieldPrefix('Sitefactory\\Bootcraft\\Administrator\\Field');
        $form->setFieldAttribute('articletext', 'type', 'ArticleLayout');

        // completeCopy() gives a copy its text.
        if ($this->isSaveAsCopy()) {
            return;
        }

        // What an older window sends would replace the text that belongs to the layout.
        $form->setFieldAttribute('articletext', 'filter', 'unset');

        if (is_string($app->getInput()->post->get('jform', [], 'array')['articletext'] ?? null)) {
            $app->enqueueMessage(Text::_('COM_BOOTCRAFT_ARTICLE_TEXT_NOT_SAVED'), 'warning');
        }
    }

    /**
     * Adds the button for the editor to the toolbar of the form.
     */
    public function addButton(): void
    {
        $app      = $this->getApplication();
        $input    = $app->getInput();
        $document = $app->getDocument();

        if (
            !$app->isClient('administrator')
            || !$document instanceof HtmlDocument
            || $input->getCmd('option') !== 'com_content'
            || $input->getCmd('view') !== 'article'
            || $input->getCmd('layout') !== 'edit'
            || !self::isOn()
            || !OpenButton::isAllowed()
        ) {
            return;
        }

        $id   = $input->getInt('id', 0);
        $user = $app->getIdentity();

        if ($id > 0) {
            $model = $this->articleModel();

            if (!$model->canEdit($id) || $model->reservedBy($id) !== null) {
                return;
            }
        } elseif (
            !$user->authorise('core.create', 'com_content')
            && !$user->getAuthorisedCategories('com_content', 'core.create')
        ) {
            return;
        }

        $this->loadTexts();
        $document->getToolbar()->customHtml(OpenButton::html($id, 'btn btn-primary'), 'bootcraft');
    }

    /**
     * "Save as Copy" sends the form without the text, because the original has a layout.
     */
    public function completeCopy(NormaliseRequestDataEvent $event): void
    {
        $this->copiedFrom = null;

        if ($event->getContext() !== ArticleModel::CONTEXT || !$this->isSaveAsCopy() || !self::isOn()) {
            return;
        }

        $id = $this->articleInForm();

        if ($id < 1 || !$this->hasLayout($id)) {
            return;
        }

        // The number comes from the browser, and Joomla does not check whether the user may see that article.
        if (!$this->articleModel()->canEdit($id)) {
            $event->getData()->articletext = '';

            return;
        }

        $original                      = $this->article($id);
        $event->getData()->articletext = $original->fulltext === ''
            ? $original->introtext
            : $original->introtext . '<hr id="system-readmore">' . $original->fulltext;
        $this->copiedFrom              = $id;
    }

    public function afterSave(Event $event): void
    {
        if (!$event instanceof AfterSaveEvent || $event->getContext() !== ArticleModel::CONTEXT || !self::isOn()) {
            return;
        }

        $id = (int) $event->getItem()->id;

        if ($this->copiedFrom !== null) {
            $this->copyLayout($this->copiedFrom, $id);
            $this->copiedFrom = null;
        }

        $app = $this->getApplication();

        if (!$app->isClient('administrator') || $app->getInput()->getCmd('option') !== 'com_content') {
            return;
        }

        // Joomla has checked the form token and the permission for the article.
        $action = $app->getInput()->post->getCmd('bootcraft_action', '');

        if ($action === 'open') {
            $app->setUserState(ArticleController::savedKey(), $id);
        } elseif ($action === 'switch-off' && OpenButton::isAllowed()) {
            $this->layouts()->switchOff($id);
        }
    }

    public function afterDelete(Event $event): void
    {
        if ($event instanceof AfterDeleteEvent && $event->getContext() === ArticleModel::CONTEXT && self::isOn()) {
            $this->layouts()->forget((int) $event->getItem()->id);
        }
    }

    public function beforeBatch(Event $event): void
    {
        $this->isBatchCopy = $event instanceof BeforeBatchEvent
            && $event->getArgument('type') === 'copy'
            && $event->getArgument('src') instanceof Content;
    }

    /**
     * Copying several articles at once has no event that names the original. But the copy has the same text as one of
     * those that were chosen.
     */
    public function afterStore(Event $event): void
    {
        $this->copyModule($event);

        if (!$this->isBatchCopy || !$event instanceof AfterStoreEvent || !$event->getArgument('result')) {
            return;
        }

        $copy = $event->getArgument('subject');

        if (!$copy instanceof Content || !self::isOn()) {
            return;
        }

        // It makes the shared code known to Joomla.
        $this->component();
        $this->isBatchCopy = false;
        $text              = Layouts::fingerprint($copy);

        foreach ((array) $this->getApplication()->getInput()->post->get('cid', [], 'int') as $id) {
            $original = $this->article((int) $id);

            if ($original !== null && (int) $copy->id !== (int) $id && Layouts::fingerprint($original) === $text) {
                $this->copyLayout((int) $id, (int) $copy->id);

                return;
            }
        }
    }

    /**
     * Joomla copies a module by loading it, and storing it again without its number. No event names both, so this
     * remembers what was loaded.
     */
    public function afterLoad(Event $event): void
    {
        $module = $event->getArgument('subject');

        if ($module instanceof Module && $event->getArgument('result')) {
            $this->loadedModules ??= new WeakMap();
            $this->loadedModules[$module] = (int) $module->id;
        }
    }

    private function copyModule(Event $event): void
    {
        $module = $event->getArgument('subject');

        if (
            !$module instanceof Module
            || $module->module !== ModuleLayouts::MODULE
            || !$event->getArgument('result')
            || !self::isOn()
        ) {
            return;
        }

        $original = $this->loadedModules[$module] ?? 0;

        if ($original > 0 && $original !== (int) $module->id) {
            $this->copyModuleLayout($original, (int) $module->id);
        }
    }

    public function afterModuleSave(Event $event): void
    {
        $app = $this->getApplication();

        if (
            !$event instanceof AfterSaveEvent
            || $event->getContext() !== ModuleModel::CONTEXT
            || $event->getItem()->module !== ModuleLayouts::MODULE
            || !$app->isClient('administrator')
            || $app->getInput()->getCmd('option') !== 'com_modules'
            || !self::isOn()
        ) {
            return;
        }

        $id = (int) $event->getItem()->id;

        if ($this->isSaveAsCopy()) {
            $this->copyModuleLayout($app->getInput()->getInt('id', 0), $id);
        } elseif ($app->getInput()->post->getCmd('bootcraft_action', '') === 'open') {
            // Joomla has checked the form token and the permission for the module.
            $app->setUserState(ModuleController::savedKey(), $id);
        }
    }

    public function afterModuleDelete(Event $event): void
    {
        if (
            $event instanceof AfterDeleteEvent
            && $event->getContext() === ModuleModel::CONTEXT
            && $event->getItem()->module === ModuleLayouts::MODULE
            && self::isOn()
        ) {
            // It makes the code of the component known to Joomla.
            $this->component();
            (new ModuleLayouts($this->getDatabase()))->forget((int) $event->getItem()->id);
        }
    }

    private function copyModuleLayout(int $from, int $to): void
    {
        /** @var ModuleModel $model */
        $model = $this->component()->getMVCFactory()
            ->createModel('Module', 'Administrator', ['ignore_request' => true]);

        if ($from > 0 && $from !== $to && $model->copyLayout($from, $to) === false) {
            $this->loadTexts();
            $this->getApplication()->enqueueMessage(Text::_('COM_BOOTCRAFT_MODULE_COPIED_WITHOUT_LAYOUT'), 'warning');
        }
    }

    private function copyLayout(int $from, int $to): void
    {
        if ($this->articleModel()->copyLayout($from, $to) === false) {
            $this->loadTexts();
            $this->getApplication()->enqueueMessage(Text::_('COM_BOOTCRAFT_ARTICLE_COPIED_WITHOUT_LAYOUT'), 'warning');
        }
    }

    /**
     * The article that Joomla's form is about. With "Save as Copy", it is the original.
     */
    private function articleInForm(): int
    {
        $app = $this->getApplication();

        return $app->getInput()->getInt($app->isClient('site') ? 'a_id' : 'id', 0);
    }

    private function isSaveAsCopy(): bool
    {
        return $this->getApplication()->getInput()->getCmd('task') === 'save2copy';
    }

    private function hasLayout(int $id): bool
    {
        $article = $this->article($id);

        return $article !== null && $this->layouts()->shown($article) !== null;
    }

    private function article(int $id): ?object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'introtext', 'fulltext']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject();
    }

    private function articleModel(): ArticleModel
    {
        return $this->component()->getMVCFactory()
            ->createModel('Article', 'Administrator', ['ignore_request' => true]);
    }

    private function layouts(): Layouts
    {
        // Booting it also makes the shared code known to Joomla.
        $this->component();

        return new Layouts($this->getDatabase());
    }

    private function component(): BootcraftComponent
    {
        return $this->getApplication()->bootComponent('com_bootcraft');
    }

    private static function isOn(): bool
    {
        return ComponentHelper::isEnabled('com_bootcraft');
    }

    /**
     * All texts are in the language file of the component, so that there is only one to translate.
     */
    private function loadTexts(): void
    {
        $language = $this->getApplication()->getLanguage();
        $language->load('com_bootcraft', JPATH_ADMINISTRATOR . '/components/com_bootcraft');
        $language->load('com_bootcraft', JPATH_ADMINISTRATOR);
    }
}
