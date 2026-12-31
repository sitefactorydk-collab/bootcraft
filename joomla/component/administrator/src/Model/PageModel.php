<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Model;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\ParameterType;
use RuntimeException;
use Sitefactory\SFPageBuilder\Administrator\Extension\SFPageBuilderComponent;
use Sitefactory\SFPageBuilder\Administrator\Page\Conflict;
use Sitefactory\SFPageBuilder\Administrator\Page\PageHistory;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Problem;
use Throwable;

defined('_JEXEC') or die;

/**
 * One page: its settings and its content.
 */
class PageModel extends AdminModel
{
    /** The permission for raw HTML. */
    public const HTML = 'html.edit';

    private const SHOWN_PROBLEMS = 10;

    /** What the form can change. "Published" is one of them, because an old form would set it back. */
    private const SETTINGS = [
        'title', 'alias', 'published', 'access', 'language', 'metadesc', 'robots', 'publish_up', 'publish_down',
    ];

    /** How many seconds to wait while the same page is being saved by somebody else. */
    private const MAX_WAIT = 10;

    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    /**
     * @var string
     */
    protected $text_prefix = 'COM_SFPAGEBUILDER_PAGES';

    /**
     * @var string
     */
    public $typeAlias = 'com_sfpagebuilder.page';

    /** @var Problem[] */
    private array $problems = [];

    private bool $isHtmlRefused = false;

    private ?Conflict $conflict = null;

    private string $storedContent = '';

    /**
     * Whether the user may edit a page. "Edit own" is enough for pages that the user has created.
     */
    public function canEdit(int $id): bool
    {
        $user  = $this->getCurrentUser();
        $asset = $id > 0 ? "com_sfpagebuilder.page.$id" : 'com_sfpagebuilder';

        if ($user->authorise('core.edit', $asset)) {
            return true;
        }

        if ($id < 1 || $user->guest || !$user->authorise('core.edit.own', $asset)) {
            return false;
        }

        $table = $this->getTable();

        return $table->load($id) && (int) $table->created_by === (int) $user->id;
    }

    /**
     * Whether raw HTML can be added and changed here. Without it, what is on a page already can stay.
     */
    public function mayUseHtml(): bool
    {
        return !$this->isHtmlRefused && $this->getCurrentUser()->authorise(self::HTML, $this->option);
    }

    /**
     * From now on, raw HTML is refused even if the user may use it. AI apps need more than the permission of the user.
     */
    public function refuseHtml(): void
    {
        $this->isHtmlRefused = true;
    }

    /**
     * @param   array  $data      Values for the form.
     * @param   bool   $loadData  Whether the form loads its own values.
     *
     * @return  Form|bool
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm(
            'com_sfpagebuilder.page',
            'page',
            ['control' => 'jform', 'load_data' => $loadData]
        );

        if (!$form) {
            return false;
        }

        // While saving, the id is in $data. While the form is shown, it is in the state of the model.
        $record = (object) ['id' => (int) ($data['id'] ?? $this->getState('page.id'))];

        if (!$this->canEditState($record)) {
            foreach (['published', 'publish_up', 'publish_down'] as $field) {
                $form->setFieldAttribute($field, 'disabled', 'true');
                $form->setFieldAttribute($field, 'filter', 'unset');
            }
        }

        return $form;
    }

    /**
     * Saves a page. Everything goes through here, so that nobody overwrites what somebody else has saved without
     * knowing it.
     *
     * "seenContent" and "seenSettings" in the data are the revisions that the user has seen. If they are given and the
     * page has changed since then, nothing is saved, and getConflict() says why. "seenSettings" is also a field of the
     * form.
     *
     * @param   array  $data  The page.
     */
    public function save($data): bool
    {
        $this->problems = [];
        $this->conflict = null;

        // Only administrators of the component may change who can do what. Joomla does not check this by itself.
        if (!$this->getCurrentUser()->authorise('core.admin', $this->option)) {
            unset($data['rules']);
        }

        $id = (int) ($data['id'] ?? 0);

        return $id < 1 ? $this->saveNow($data) : $this->alone($id, fn (): bool => $this->saveNow($data));
    }

    /**
     * Why the page was not saved, if that was because of somebody else.
     */
    public function getConflict(): ?Conflict
    {
        return $this->conflict;
    }

    /**
     * The content as it was saved last by this model.
     */
    public function getStoredContent(): string
    {
        return $this->storedContent;
    }

    /**
     * Changes with the content of a page.
     */
    public static function contentRevision(string $content): string
    {
        return hash('xxh128', $content);
    }

    /**
     * Changes with everything that can be changed in the form.
     */
    public static function settingsRevision(object $page): string
    {
        return hash('xxh128', (string) json_encode(
            array_map(static fn (string $name): string => (string) ($page->$name ?? ''), self::SETTINGS),
            JSON_INVALID_UTF8_SUBSTITUTE
        ));
    }

    /**
     * Who else is working on the page now. While somebody is, nobody else can open or save it.
     */
    public function reservedBy(int $id): ?Conflict
    {
        $page = $this->row($id);

        return $page === null ? null : $this->reservation($page);
    }

    /**
     * Turns saved content into a page.
     *
     * @throws InvalidPage
     */
    public function readContent(string $content): Page
    {
        return $this->getPageReader()->readStored($content);
    }

    /**
     * What was wrong with the content when it was saved last. The texts are not escaped.
     *
     * @return  list<array{path: string, message: string}>
     */
    public function getProblems(): array
    {
        return self::describeProblems($this->problems);
    }

    /**
     * @param   Problem[]  $problems
     *
     * @return  list<array{path: string, message: string}> Not escaped, and only the first ones.
     */
    public static function describeProblems(array $problems): array
    {
        return array_map(
            static fn (Problem $problem): array => ['path' => $problem->path, 'message' => self::text($problem)],
            array_slice($problems, 0, self::SHOWN_PROBLEMS)
        );
    }

    protected function loadFormData(): object
    {
        $data = $this->getItem();

        // The settings form does not hold the content. The editor saves it on its own.
        unset($data->content);

        if (!$data->id) {
            $data->access = Factory::getApplication()->get('access', 1);
        }

        // What the user typed, if it could not be saved.
        $typed = Factory::getApplication()->getUserState('com_sfpagebuilder.edit.page.data');

        $data->seenSettings = self::settingsRevision($data);

        foreach ((array) $typed as $name => $value) {
            if ($name !== 'seenSettings') {
                $data->$name = $value;
            } elseif ($data->id && $value !== '' && $value !== $data->seenSettings) {
                // The user knows now, so saving again is meant.
                Factory::getApplication()->enqueueMessage(Text::sprintf(
                    'COM_SFPAGEBUILDER_WARNING_SETTINGS_CHANGED',
                    htmlspecialchars($this->nameOf((int) $data->modified_by), ENT_QUOTES, 'UTF-8')
                ), 'warning');
            }
        }

        $this->preprocessData('com_sfpagebuilder.page', $data);

        return $data;
    }

    /**
     * Checks the content. Everything that is saved comes through here, whether it was sent by a form or not.
     *
     * @param   \Sitefactory\SFPageBuilder\Administrator\Table\PageTable  $table  The page.
     *
     * @throws  RuntimeException
     */
    protected function prepareTable($table): void
    {
        $saved   = $table->id ? $this->row((int) $table->id)?->content : null;
        $content = trim((string) $table->content);

        $table->published ??= 0;

        if ($content === '') {
            $table->content = (new Page([]))->toJson();

            return;
        }

        if ($content === $saved) {
            return;
        }

        try {
            $before = $saved === null ? null : $this->readContent($saved);
        } catch (InvalidPage) {
            // The saved content is damaged. The user must be able to replace it.
            $before = null;
        }

        try {
            $table->content = $this->getPageReader()
                ->read($content, $before, ComponentHelper::filterText(...), $this->mayUseHtml())
                ->toJson();
        } catch (InvalidPage $e) {
            $this->problems = $e->problems;

            throw new RuntimeException($this->describe($e->problems));
        }
    }

    /**
     * Pages are deleted from the trash only.
     *
     * @param   object  $record  The page.
     */
    protected function canDelete($record): bool
    {
        return !empty($record->id)
            && (int) $record->published === -2
            && $this->getCurrentUser()->authorise('core.delete', 'com_sfpagebuilder.page.' . (int) $record->id);
    }

    /**
     * @param   object  $record  The page.
     */
    protected function canEditState($record): bool
    {
        return $this->getCurrentUser()->authorise(
            'core.edit.state',
            empty($record->id) ? 'com_sfpagebuilder' : 'com_sfpagebuilder.page.' . (int) $record->id
        );
    }

    private function getPageReader(): PageReader
    {
        /** @var SFPageBuilderComponent $component */
        $component = Factory::getApplication()->bootComponent('com_sfpagebuilder');

        return $component->getPageReader();
    }

    /**
     * @param   array  $data  The page.
     */
    private function saveNow(array $data): bool
    {
        $id     = (int) ($data['id'] ?? 0);
        $before = $id > 0 ? $this->row($id) : null;

        if ($before !== null && ($this->conflict = $this->conflictWith($before, $data)) !== null) {
            $this->setError(Text::_($this->conflict->isOpen
                ? 'COM_SFPAGEBUILDER_ERROR_PAGE_RESERVED'
                : 'COM_SFPAGEBUILDER_ERROR_PAGE_CHANGED'));

            return false;
        }

        unset($data['seenContent'], $data['seenSettings']);

        if (!parent::save($data)) {
            return false;
        }

        $after = $this->row((int) $this->getState('page.id'));

        if ($after !== null) {
            $this->storedContent = $after->content;
            $this->remember($before, $after);
        }

        return true;
    }

    private function conflictWith(object $page, array $data): ?Conflict
    {
        $reservation = $this->reservation($page);

        if ($reservation !== null) {
            return $reservation;
        }

        $content = $data['seenContent'] ?? null;

        if (
            $content !== null
            && $content !== self::contentRevision($page->content)
            // An answer that got lost must not look like somebody else.
            && ($data['content'] ?? null) !== $page->content
        ) {
            $newest  = (new PageHistory($this->getDatabase()))->newest((int) $page->id);
            $isKnown = $newest !== null && $newest->sha1_hash === sha1($page->content);

            return new Conflict(
                $this->nameOf((int) ($isKnown ? $newest->editor_user_id : $page->modified_by)),
                Factory::getDate($isKnown ? $newest->save_date : $page->modified)->toISO8601(),
                false
            );
        }

        $settings = (string) ($data['seenSettings'] ?? '');

        return $settings === '' || $settings === self::settingsRevision($page) ? null : new Conflict(
            $this->nameOf((int) $page->modified_by),
            Factory::getDate($page->modified)->toISO8601(),
            false
        );
    }

    private function reservation(object $page): ?Conflict
    {
        $userId = (int) $page->checked_out;

        return $userId === 0 || $userId === (int) $this->getCurrentUser()->id ? null : new Conflict(
            $this->nameOf($userId),
            Factory::getDate($page->checked_out_time ?: 'now')->toISO8601(),
            true
        );
    }

    /**
     * Keeps the new content as a version, and also the one before. It may be from a time without versions.
     */
    private function remember(?object $before, object $after): void
    {
        if ($before?->content === $after->content) {
            return;
        }

        $history = new PageHistory($this->getDatabase());

        try {
            foreach ([$before, $after] as $page) {
                if ($page !== null && $page->content !== '' && $page->content !== (new Page([]))->toJson()) {
                    $history->add(
                        (int) $page->id,
                        $page->title,
                        $page->content,
                        (int) $page->modified_by,
                        $page->modified
                    );
                }
            }
        } catch (Throwable $e) {
            // The page itself is saved.
            Log::add("Page $after->id has no new version: {$e->getMessage()}", Log::ERROR, 'com_sfpagebuilder');
        }
    }

    /**
     * Nobody else can save the same page while this runs. Otherwise, two people could save at the same moment, and both
     * would see that nothing has changed.
     *
     * A transaction would not do: Joomla locks the table of permissions while it saves, and that ends a transaction.
     *
     * @param   callable(): bool  $do
     */
    private function alone(int $id, callable $do): bool
    {
        $db   = $this->getDatabase();
        // The server may have other databases with other websites.
        $name = $db->quote('sfpb-' . md5(Factory::getApplication()->get('db') . $db->getPrefix() . $id));

        if ((int) $db->setQuery("SELECT GET_LOCK($name, " . self::MAX_WAIT . ')')->loadResult() !== 1) {
            $this->setError(Text::_('COM_SFPAGEBUILDER_ERROR_PAGE_BUSY'));

            return false;
        }

        try {
            return $do();
        } finally {
            $db->setQuery("SELECT RELEASE_LOCK($name)")->loadResult();
        }
    }

    private function row(int $id): ?object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName([
                'id', 'content', 'modified', 'modified_by', 'checked_out', 'checked_out_time', ...self::SETTINGS,
            ]))
            ->from($db->quoteName('#__sfpagebuilder_pages'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject();
    }

    private function nameOf(int $userId): string
    {
        return (string) Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userId)->name;
    }

    /**
     * Messages in Joomla may contain HTML, and problems can quote what the user sent.
     *
     * @param   Problem[]  $problems
     */
    private function describe(array $problems): string
    {
        $lines = [Text::_('COM_SFPAGEBUILDER_ERROR_CONTENT_INVALID')];

        foreach (array_slice($problems, 0, self::SHOWN_PROBLEMS) as $problem) {
            $lines[] = htmlspecialchars(self::text($problem), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if (count($problems) > self::SHOWN_PROBLEMS) {
            $lines[] = Text::plural('COM_SFPAGEBUILDER_N_MORE_PROBLEMS', count($problems) - self::SHOWN_PROBLEMS);
        }

        return implode('<br>', $lines);
    }

    private static function text(Problem $problem): string
    {
        return Text::_('COM_SFPAGEBUILDER_PROBLEM_' . strtoupper($problem->code)) . " [$problem]";
    }
}
