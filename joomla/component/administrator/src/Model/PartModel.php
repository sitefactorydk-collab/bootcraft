<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Model;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;
use Sitefactory\Bootcraft\Administrator\Page\Conflict;
use Sitefactory\Bootcraft\Administrator\Page\EditableContent;
use Sitefactory\Bootcraft\Administrator\Page\PageHistory;
use Sitefactory\Bootcraft\Administrator\Page\SaveLock;
use Sitefactory\Bootcraft\Administrator\Page\SavesContent;
use Sitefactory\Bootcraft\Administrator\Part\PartRules;
use Sitefactory\Bootcraft\Administrator\Part\Parts;
use Sitefactory\Bootcraft\Elements\Starters;
use Throwable;

defined('_JEXEC') or die;

/**
 * One header or footer: where it appears, and its content.
 */
class PartModel extends AdminModel implements EditableContent
{
    use SavesContent;

    /** The permission for everything about headers and footers. A change reaches the whole website at once. */
    public const PERMISSION = 'part.edit';

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    /**
     * @var string
     */
    protected $text_prefix = 'COM_BOOTCRAFT_PARTS';

    /**
     * @var string
     */
    public $typeAlias = 'com_bootcraft.part';

    public static function admits(?User $user): bool
    {
        return $user !== null && !$user->guest && $user->authorise(self::PERMISSION, 'com_bootcraft');
    }

    public function canEdit(int $id): bool
    {
        return self::admits($this->getCurrentUser()) && $this->row($id) !== null;
    }

    public function reservedBy(int $id): ?Conflict
    {
        $part = $this->row($id);

        return $part === null ? null : Conflict::reservation($part, (int) $this->getCurrentUser()->id);
    }

    public function contentOf(int $id): string
    {
        return (string) $this->row($id)?->content;
    }

    public function revisionOf(int $id): string
    {
        return PageModel::contentRevision($this->contentOf($id));
    }

    /**
     * @param   array  $data      Values for the form.
     * @param   bool   $loadData  Whether the form loads its own values.
     *
     * @return  Form|bool
     */
    public function getForm($data = [], $loadData = true)
    {
        return $this->loadForm('com_bootcraft.part', 'part', ['control' => 'jform', 'load_data' => $loadData]) ?: false;
    }

    /**
     * Only a header can stay at the top.
     *
     * @param   Form    $form   The form.
     * @param   mixed   $data   Its values.
     * @param   string  $group  The group of plugins that may change it.
     */
    protected function preprocessForm(Form $form, $data, $group = 'content'): void
    {
        if ((((array) $data)['kind'] ?? '') === Parts::FOOTER) {
            $form->removeField('sticky');
        }

        parent::preprocessForm($form, $data, $group);
    }

    /**
     * @param   int|null  $pk  The header or footer.
     */
    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if ($item) {
            $item->menu_items = PartRules::menuItems((string) $item->menu_items);
        }

        return $item;
    }

    /**
     * Saves the settings. The editor saves the content on its own, with saveContent().
     *
     * @param   array  $data  The settings.
     */
    public function save($data): bool
    {
        $id = (int) ($data['id'] ?? 0);
        unset($data['content']);

        $data['menu_items'] = json_encode(array_values(array_unique(array_filter(
            array_map('intval', (array) ($data['menu_items'] ?? []))
        ))));

        if ($id < 1) {
            return parent::save(['content' => $this->starter((string) ($data['kind'] ?? ''))] + $data);
        }

        // A header does not become a footer. Everything else about it depends on that.
        unset($data['kind']);

        $other = $this->reservedBy($id);

        if ($other !== null) {
            $this->isFree($other);

            return false;
        }

        $isSaved = SaveLock::run($this->getDatabase(), "part-$id", fn (): bool => parent::save($data));

        if ($isSaved === null) {
            $this->setError(Text::_('COM_BOOTCRAFT_ERROR_PAGE_BUSY'));
        }

        return $isSaved === true;
    }

    protected function loadFormData(): object
    {
        $data = $this->getItem();
        unset($data->content);

        if (!$data->id) {
            // From the address of the button "New Header" or "New Footer".
            $kind       = Factory::getApplication()->getInput()->getCmd('kind');
            $data->kind = in_array($kind, Parts::KINDS, true) ? $kind : Parts::HEADER;
        }

        // What the user typed, if it could not be saved.
        foreach ((array) Factory::getApplication()->getUserState('com_bootcraft.edit.part.data') as $name => $value) {
            $data->$name = $value;
        }

        $this->preprocessData('com_bootcraft.part', $data);

        return $data;
    }

    /**
     * They are deleted from the trash only.
     *
     * @param   object  $record  The header or footer.
     */
    protected function canDelete($record): bool
    {
        return !empty($record->id) && (int) $record->published === -2 && self::admits($this->getCurrentUser());
    }

    /**
     * @param   object  $record  The header or footer.
     */
    protected function canEditState($record): bool
    {
        return self::admits($this->getCurrentUser());
    }

    /**
     * Headers and footers are on every page, so extensions that keep whole pages have to forget them.
     *
     * @param   string|null  $group  Not used.
     */
    protected function cleanCache($group = null): void
    {
        foreach (['com_bootcraft', 'com_modules', 'page'] as $name) {
            parent::cleanCache($name);
        }
    }

    private static function kind(): string
    {
        return 'part';
    }

    private function saveNow(int $id, string $content, string $seen): bool
    {
        $part = $this->row($id);

        if ($part === null) {
            $this->setError(Text::_('COM_BOOTCRAFT_PARTS_ERROR_NOT_FOUND'));

            return false;
        }

        $page = $this->isFree($this->conflictWith($part, $content, $seen))
            ? $this->check($content, $part->content)
            : null;

        if ($page === null) {
            return false;
        }

        $new    = $page->toJson();
        $userId = (int) $this->getCurrentUser()->id;
        $row    = (object) [
            'id'          => $id,
            'content'     => $new,
            'modified'    => Factory::getDate()->toSql(),
            'modified_by' => $userId,
        ];
        $this->getDatabase()->updateObject(Parts::TABLE, $row, 'id');
        $this->remember($part, $new, $userId);
        $this->saved = ['content' => $new, 'revision' => PageModel::contentRevision($new)];
        $this->cleanCache();

        return true;
    }

    private function conflictWith(object $part, string $content, string $seen): ?Conflict
    {
        $reservation = Conflict::reservation($part, (int) $this->getCurrentUser()->id);

        if ($reservation !== null) {
            return $reservation;
        }

        // An answer that got lost must not look like somebody else.
        return $seen === PageModel::contentRevision($part->content) || $content === $part->content
            ? null
            : Conflict::by((int) $part->modified_by, $part->modified);
    }

    /**
     * Keeps the new content as a version. The first time, also what was there before.
     */
    private function remember(object $part, string $content, int $userId): void
    {
        $history = new PageHistory($this->getDatabase(), 'part');
        $id      = (int) $part->id;

        try {
            $history->add($id, $part->title, $part->content, (int) $part->modified_by, $part->modified);
            $history->add($id, $part->title, $content, $userId, Factory::getDate()->toSql());
        } catch (Throwable $e) {
            // The content itself is saved.
            Log::add("Part $id has no new version: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');
        }
    }

    /**
     * What a new header or footer begins with, so that nobody starts with an empty page.
     */
    private function starter(string $kind): string
    {
        // Booting it makes the shared code known to Joomla.
        $this->component();

        $app  = Factory::getApplication();
        $home = $app->getMenu('site')->getDefault();

        return in_array($kind, Parts::KINDS, true)
            ? Starters::page($kind, (string) $app->get('sitename'), (string) $home?->menutype)
            : '';
    }

    private function row(int $id): ?object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName([
                'id', 'title', 'content', 'modified', 'modified_by', 'checked_out', 'checked_out_time',
            ]))
            ->from($db->quoteName(Parts::TABLE))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject();
    }
}
