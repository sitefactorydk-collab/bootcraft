<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Model;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Model\PrepareDataEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\TagsHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Component\Content\Administrator\Model\ArticleModel as ContentModel;
use Joomla\Database\ParameterType;
use Joomla\Event\DispatcherInterface;
use Sitefactory\Bootcraft\Administrator\Article\Layouts;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Page\Conflict;
use Sitefactory\Bootcraft\Administrator\Page\EditableContent;
use Sitefactory\Bootcraft\Administrator\Page\PageHistory;
use Sitefactory\Bootcraft\Administrator\Page\SaveLock;
use Sitefactory\Bootcraft\Elements\HtmlImport;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\Problem;
use Throwable;

defined('_JEXEC') or die;

/**
 * The content of an article in the editor. Joomla's own model saves the article, with a readable copy of the layout as
 * its text. So workflows, search, versions, feeds and everything else in Joomla work as with any other article.
 */
class ArticleModel extends BaseDatabaseModel implements EditableContent
{
    public const CONTEXT = 'com_content.article';

    /** What PrepareDataEvent may add, but must not come back: Joomla keeps these values if they are not given. */
    private const KEPT_BY_JOOMLA = ['com_fields'];

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    /** @var Problem[] */
    private array $problems = [];

    private ?Conflict $conflict = null;

    /** @var array{content: string, revision: string} */
    private array $saved = ['content' => '', 'revision' => ''];

    /**
     * Joomla's rule for articles. "Edit own" is enough for articles that the user has created.
     */
    public function canEdit(int $id): bool
    {
        $user  = $this->getCurrentUser();
        $asset = self::CONTEXT . ".$id";

        if ($id < 1 || $user->guest) {
            return false;
        }

        return $user->authorise('core.edit', $asset) || (
            $user->authorise('core.edit.own', $asset)
            && (int) $this->article($id)?->created_by === (int) $user->id
        );
    }

    /**
     * Whether raw HTML can be added and changed here. Without it, what is in the article already can stay.
     */
    public function mayUseHtml(): bool
    {
        return (bool) $this->getCurrentUser()->authorise(PageModel::HTML, $this->option);
    }

    public function reservedBy(int $id): ?Conflict
    {
        $article = $this->article($id);

        return $article === null ? null : Conflict::reservation($article, (int) $this->getCurrentUser()->id);
    }

    /**
     * The layout that visitors see. It is empty if they see the text, because then the text is what counts.
     */
    public function contentOf(int $id): string
    {
        $article = $this->article($id);

        return $article === null ? '' : (string) $this->layouts()->shown($article);
    }

    /**
     * The text belongs to it, because it can be changed without the editor.
     */
    public function revisionOf(int $id): string
    {
        $article = $this->article($id);

        return $article === null
            ? ''
            : PageModel::contentRevision($this->layouts()->shown($article) . "\n" . Layouts::fingerprint($article));
    }

    /**
     * @throws InvalidPage
     */
    public function readContent(string $content): Page
    {
        return $this->component()->getPageReader()->readStored($content);
    }

    /**
     * What the article could start with in the editor if visitors do not see a layout now.
     *
     * @return  array{layout: ?string, text: ?string, lost: string[]}  The layout that it had before, and its text as a
     *          page. Null if there is none. "lost" lists the tags that the text has, but the page cannot have.
     */
    public function beginnings(int $id): array
    {
        $article = $this->article($id);
        $layout  = $this->layouts()->row($id)?->content;
        $text    = HtmlImport::from($article?->introtext . "\n" . $article?->fulltext);

        try {
            $page = $this->component()->getPageReader()->readStored($text['page']);
        } catch (InvalidPage) {
            return ['layout' => $layout, 'text' => null, 'lost' => $text['lost']];
        }

        return ['layout' => $layout, 'text' => $page->root === [] ? null : $page->toJson(), 'lost' => $text['lost']];
    }

    /**
     * Whether the layout that was switched off still says the same as the text.
     */
    public function fitsText(int $id): bool
    {
        $article = $this->article($id);

        return $article !== null && $this->layouts()->row($id)?->text === Layouts::fingerprint($article);
    }

    public function saveContent(int $id, string $content, string $seen): bool
    {
        $this->problems = [];
        $this->conflict = null;

        $isSaved = SaveLock::run(
            $this->getDatabase(),
            "article-$id",
            fn (): bool => $this->saveNow($id, $content, $seen)
        );

        if ($isSaved === null) {
            $this->setError(Text::_('COM_BOOTCRAFT_ERROR_PAGE_BUSY'));
        }

        return $isSaved === true;
    }

    public function getSaved(): array
    {
        return $this->saved;
    }

    public function getConflict(): ?Conflict
    {
        return $this->conflict;
    }

    public function getProblems(): array
    {
        return PageModel::describeProblems($this->problems);
    }

    /**
     * Reserves the article as Joomla does.
     */
    public function checkout(int $id): bool
    {
        return (bool) $this->contentModel()->checkout($id);
    }

    public function checkin(int $id): bool
    {
        return (bool) $this->contentModel()->checkin($id);
    }

    public function article(int $id): ?object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName([
                'id', 'title', 'alias', 'introtext', 'fulltext', 'state', 'catid', 'language', 'created_by', 'modified',
                'modified_by', 'created', 'checked_out', 'checked_out_time',
            ]))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject();
    }

    /**
     * Gives a copy of an article the layout of the original. The copy has the same text already.
     *
     * Whoever copies it must be allowed to save everything in it. Otherwise, the copy is a normal article.
     *
     * @return  bool|null  Null if the original has no layout.
     */
    public function copyLayout(int $from, int $to): ?bool
    {
        $content = $this->contentOf($from);
        $article = $this->article($to);

        if ($content === '' || $article === null) {
            return null;
        }

        try {
            $page = $this->component()->getPageReader()->read(
                $content,
                null,
                ComponentHelper::filterText(...),
                $this->mayUseHtml()
            );
        } catch (InvalidPage) {
            return false;
        }

        $this->remember($article, $page->toJson());

        return true;
    }

    private function saveNow(int $id, string $content, string $seen): bool
    {
        $article = $this->article($id);

        if ($article === null) {
            $this->setError(Text::_('COM_BOOTCRAFT_ERROR_ARTICLE_NOT_FOUND'));

            return false;
        }

        $this->conflict = $this->conflictWith($article, $content, $seen);

        if ($this->conflict !== null) {
            $this->setError(Text::_($this->conflict->isOpen
                ? 'COM_BOOTCRAFT_ERROR_PAGE_RESERVED'
                : 'COM_BOOTCRAFT_ERROR_PAGE_CHANGED'));

            return false;
        }

        try {
            $page = $this->check($id, $content);
        } catch (InvalidPage $e) {
            $this->problems = $e->problems;

            return false;
        }

        if (!$this->saveText($article, $this->component()->getReadableCopy($page))) {
            return false;
        }

        // Plugins may have changed the text, so this looks at what is stored.
        $this->remember($this->article($id) ?? $article, $page->toJson());
        $this->saved = ['content' => $page->toJson(), 'revision' => $this->revisionOf($id)];

        // Joomla has emptied this cache before the layout was stored.
        $this->cleanCache('com_content');

        return true;
    }

    /**
     * Checks the content. The same rules apply as for pages.
     *
     * @throws InvalidPage
     */
    private function check(int $id, string $content): Page
    {
        // Also the layout that visitors do not see now: it was checked when it was saved.
        $saved = $this->contentOf($id) ?: (string) $this->layouts()->row($id)?->content;

        try {
            $before = $saved === '' ? null : $this->readContent($saved);
        } catch (InvalidPage) {
            // It is damaged. The user must be able to replace it.
            $before = null;
        }

        return $this->component()->getPageReader()->read(
            $content,
            $before,
            ComponentHelper::filterText(...),
            $this->mayUseHtml()
        );
    }

    private function conflictWith(object $article, string $content, string $seen): ?Conflict
    {
        $reservation = Conflict::reservation($article, (int) $this->getCurrentUser()->id);

        if ($reservation !== null) {
            return $reservation;
        }

        $id = (int) $article->id;

        // An answer that got lost must not look like somebody else.
        return $seen === $this->revisionOf($id) || $content === $this->contentOf($id)
            ? null
            : Conflict::by((int) $article->modified_by, $article->modified ?: $article->created);
    }

    /**
     * @param   array{intro: string, rest: string}  $text
     */
    private function saveText(object $article, array $text): bool
    {
        $model = $this->contentModel();
        $data  = [
            'id'          => (int) $article->id,
            'catid'       => (int) $article->catid,
            'title'       => $article->title,
            'alias'       => $article->alias,
            'language'    => $article->language,
            'articletext' => $text['rest'] === ''
                ? $text['intro']
                : $text['intro'] . '<hr id="system-readmore">' . $text['rest'],
        ] + $this->otherData($model, (int) $article->id);

        if ($model->save($data)) {
            return true;
        }

        $this->setError($model->getError() ?: Text::_('COM_BOOTCRAFT_ERROR_ARTICLE_NOT_SAVED'));

        return false;
    }

    /**
     * Joomla deletes the tags of an article, and plugins what they have stored with it, if they are not given when it
     * is saved. So this collects them as the form of the article does.
     *
     * @return  array<string, mixed>
     */
    private function otherData(ContentModel $model, int $id): array
    {
        $tags = new TagsHelper();
        $tags = array_filter(explode(',', (string) $tags->getTagIds($id, self::CONTEXT)));

        $before     = get_object_vars($model->getItem($id));
        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
        $data       = (object) $before;
        PluginHelper::importPlugin('content', null, true, $dispatcher);
        $after      = $dispatcher->dispatch('onContentPrepareData', new PrepareDataEvent('onContentPrepareData', [
            'context' => self::CONTEXT, 'data' => &$data, 'subject' => new \stdClass(),
        ]))->getArgument('data', $data);

        return ['tags' => $tags] + array_diff_key((array) $after, $before, array_flip(self::KEPT_BY_JOOMLA));
    }

    /**
     * Stores the layout next to the text that the article has now, and keeps it as a version.
     */
    private function remember(object $article, string $content): void
    {
        $id     = (int) $article->id;
        $text   = Layouts::fingerprint($article);
        $userId = (int) $this->getCurrentUser()->id;

        $this->layouts()->save($id, $content, $text, $userId);

        try {
            (new PageHistory($this->getDatabase(), 'article'))
                ->add($id, $article->title, $content, $userId, Factory::getDate()->toSql(), $text);
        } catch (Throwable $e) {
            // The article itself is saved.
            Log::add("Article $id has no new version: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');
        }
    }

    private function contentModel(): ContentModel
    {
        $app      = Factory::getApplication();
        $language = $app->getLanguage();
        // Its messages.
        $language->load('com_content', JPATH_ADMINISTRATOR)
            || $language->load('com_content', JPATH_ADMINISTRATOR . '/components/com_content');

        return $app->bootComponent('com_content')->getMVCFactory()
            ->createModel('Article', 'Administrator', ['ignore_request' => true]);
    }

    private function layouts(): Layouts
    {
        return new Layouts($this->getDatabase());
    }

    private function component(): BootcraftComponent
    {
        return Factory::getApplication()->bootComponent('com_bootcraft');
    }
}
