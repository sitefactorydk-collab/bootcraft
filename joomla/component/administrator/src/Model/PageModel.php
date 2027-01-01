<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Model;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\ParameterType;
use Joomla\String\StringHelper;
use RuntimeException;
use SimpleXMLElement;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Helper\AssociationsHelper;
use Sitefactory\Bootcraft\Administrator\Page\Conflict;
use Sitefactory\Bootcraft\Administrator\Page\EditableContent;
use Sitefactory\Bootcraft\Administrator\Page\PageHistory;
use Sitefactory\Bootcraft\Administrator\Page\SaveLock;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Problem;
use Throwable;

defined('_JEXEC') or die;

/**
 * One page: its settings and its content.
 */
class PageModel extends AdminModel implements EditableContent
{
    /** The permission for raw HTML. */
    public const HTML = 'html.edit';

    private const SHOWN_PROBLEMS = 10;

    /** What the form can change. "Published" is one of them, because an old form would set it back. */
    private const SETTINGS = [
        'title', 'alias', 'published', 'access', 'language', 'metadesc', 'robots', 'publish_up', 'publish_down',
    ];

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    /**
     * @var string
     */
    protected $text_prefix = 'COM_BOOTCRAFT_PAGES';

    /**
     * @var string
     */
    public $typeAlias = 'com_bootcraft.page';

    /**
     * Joomla then saves which pages are translations of each other, and deletes it together with a page.
     *
     * @var string
     */
    protected $associationsContext = AssociationsHelper::CONTEXT;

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
        $asset = $id > 0 ? "com_bootcraft.page.$id" : 'com_bootcraft';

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
            'com_bootcraft.page',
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

        if (is_array($data['associations'] ?? null)) {
            // After a change of the language, a page could become a translation of itself.
            $data['associations'] = array_diff($data['associations'], [(string) $id]);
        }

        if ($id < 1) {
            $input = Factory::getApplication()->getInput();

            // The form does not hold the content, so that of the original has to be added.
            if (!isset($data['content']) && $input->getCmd('task') === 'save2copy') {
                $data = $this->prepareCopy($input->getInt('id', 0), $data);
            }

            return $this->saveNow($data);
        }

        $isSaved = SaveLock::run($this->getDatabase(), (string) $id, fn (): bool => $this->saveNow($data));

        if ($isSaved === null) {
            $this->setError(Text::_('COM_BOOTCRAFT_ERROR_PAGE_BUSY'));
        }

        return $isSaved === true;
    }

    public function saveContent(int $id, string $content, string $seen): bool
    {
        return $this->save(['id' => $id, 'content' => $content, 'seenContent' => $seen]);
    }

    public function contentOf(int $id): string
    {
        return (string) $this->row($id)?->content;
    }

    public function revisionOf(int $id): string
    {
        return self::contentRevision($this->contentOf($id));
    }

    /**
     * Why the page was not saved, if that was because of somebody else.
     */
    public function getConflict(): ?Conflict
    {
        return $this->conflict;
    }

    public function getSaved(): array
    {
        return ['content' => $this->storedContent, 'revision' => self::contentRevision($this->storedContent)];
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

        return $page === null ? null : Conflict::reservation($page, (int) $this->getCurrentUser()->id);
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

    /**
     * @param   int|null  $pk  The page.
     */
    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if ($item && Associations::isEnabled()) {
            $id                 = (int) $item->id;
            $item->associations = $id < 1 ? [] : AssociationsHelper::ofPages([$id])[$id] ?? [];
        }

        return $item;
    }

    /**
     * Adds a field for the translation into each language.
     *
     * @param   Form    $form   The form.
     * @param   mixed   $data   Its values.
     * @param   string  $group  The group of plugins that may change it.
     */
    protected function preprocessForm(Form $form, $data, $group = 'content'): void
    {
        $languages = Associations::isEnabled()
            ? LanguageHelper::getContentLanguages(false, false, null, 'ordering', 'asc')
            : [];

        if (count($languages) > 1) {
            $xml = new SimpleXMLElement(
                '<form><fields name="associations"><fieldset name="item_associations"/></fields></form>'
            );
            $fields = $xml->fields->fieldset;
            $fields->addAttribute('addfieldprefix', 'Sitefactory\\Bootcraft\\Administrator\\Field');

            foreach ($languages as $language) {
                $field = $fields->addChild('field');
                $field->addAttribute('name', $language->lang_code);
                $field->addAttribute('type', 'page');
                $field->addAttribute('language', $language->lang_code);
                $field->addAttribute('label', $language->title);
                $field->addAttribute('translate_label', 'false');
                $field->addAttribute('validate', 'options');
                // A page is not its own translation, and one for all languages has none.
                $field->addAttribute('showon', ".language!:$language->lang_code[AND].language!:*");
                $field->addChild('option', 'COM_BOOTCRAFT_NO_TRANSLATION')->addAttribute('value', '');
            }

            $form->load($xml, false);
        }

        parent::preprocessForm($form, $data, $group);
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
        $typed = Factory::getApplication()->getUserState('com_bootcraft.edit.page.data');

        $data->seenSettings = self::settingsRevision($data);

        foreach ((array) $typed as $name => $value) {
            if ($name !== 'seenSettings') {
                $data->$name = $value;
            } elseif ($data->id && $value !== '' && $value !== $data->seenSettings) {
                // The user knows now, so saving again is meant.
                Factory::getApplication()->enqueueMessage(Text::sprintf(
                    'COM_BOOTCRAFT_WARNING_SETTINGS_CHANGED',
                    htmlspecialchars(Conflict::by((int) $data->modified_by, 'now')->by, ENT_QUOTES, 'UTF-8')
                ), 'warning');
            }
        }

        $this->preprocessData('com_bootcraft.page', $data);

        return $data;
    }

    /**
     * Checks the content. Everything that is saved comes through here, whether it was sent by a form or not.
     *
     * @param   \Sitefactory\Bootcraft\Administrator\Table\PageTable  $table  The page.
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
            && $this->getCurrentUser()->authorise('core.delete', 'com_bootcraft.page.' . (int) $record->id);
    }

    /**
     * @param   object  $record  The page.
     */
    protected function canEditState($record): bool
    {
        return $this->getCurrentUser()->authorise(
            'core.edit.state',
            empty($record->id) ? 'com_bootcraft' : 'com_bootcraft.page.' . (int) $record->id
        );
    }

    /**
     * What a copy of a page starts with: the same settings as in the form, and the content that is stored. The copy is
     * not published.
     *
     * @param   int                   $id    The original.
     * @param   array<string, mixed>  $data  The checked form.
     *
     * @return  array<string, mixed>
     */
    private function prepareCopy(int $id, array $data): array
    {
        $original = $this->row($id);

        if ($original === null || !$this->canEdit($id)) {
            return $data;
        }

        // Pages in different languages can have the same title and alias.
        if ($data['language'] === $original->language) {
            $data['title'] = $data['title'] === $original->title
                ? StringHelper::increment($original->title)
                : $data['title'];
            $data['alias'] = $data['alias'] === $original->alias ? '' : $data['alias'];
        }

        return ['content' => $original->content, 'published' => 0] + $data;
    }

    private function getPageReader(): PageReader
    {
        /** @var BootcraftComponent $component */
        $component = Factory::getApplication()->bootComponent('com_bootcraft');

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
                ? 'COM_BOOTCRAFT_ERROR_PAGE_RESERVED'
                : 'COM_BOOTCRAFT_ERROR_PAGE_CHANGED'));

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
        $reservation = Conflict::reservation($page, (int) $this->getCurrentUser()->id);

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

            return Conflict::by(
                (int) ($isKnown ? $newest->editor_user_id : $page->modified_by),
                $isKnown ? $newest->save_date : $page->modified
            );
        }

        $settings = (string) ($data['seenSettings'] ?? '');

        return $settings === '' || $settings === self::settingsRevision($page)
            ? null
            : Conflict::by((int) $page->modified_by, $page->modified);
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
            Log::add("Page $after->id has no new version: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');
        }
    }

    private function row(int $id): ?object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName([
                'id', 'content', 'modified', 'modified_by', 'checked_out', 'checked_out_time', ...self::SETTINGS,
            ]))
            ->from($db->quoteName('#__bootcraft_pages'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject();
    }

    /**
     * Messages in Joomla may contain HTML, and problems can quote what the user sent.
     *
     * @param   Problem[]  $problems
     */
    private function describe(array $problems): string
    {
        $lines = [Text::_('COM_BOOTCRAFT_ERROR_CONTENT_INVALID')];

        foreach (array_slice($problems, 0, self::SHOWN_PROBLEMS) as $problem) {
            $lines[] = htmlspecialchars(self::text($problem), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if (count($problems) > self::SHOWN_PROBLEMS) {
            $lines[] = Text::plural('COM_BOOTCRAFT_N_MORE_PROBLEMS', count($problems) - self::SHOWN_PROBLEMS);
        }

        return implode('<br>', $lines);
    }

    private static function text(Problem $problem): string
    {
        return Text::_('COM_BOOTCRAFT_PROBLEM_' . strtoupper($problem->code)) . " [$problem]";
    }
}
