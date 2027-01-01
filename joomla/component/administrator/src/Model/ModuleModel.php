<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Model;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Component\Modules\Administrator\Model\ModuleModel as JoomlaModel;
use Joomla\Database\ParameterType;
use Sitefactory\Bootcraft\Administrator\Module\Layouts;
use Sitefactory\Bootcraft\Administrator\Page\Conflict;
use Sitefactory\Bootcraft\Administrator\Page\EditableContent;
use Sitefactory\Bootcraft\Administrator\Page\PageHistory;
use Sitefactory\Bootcraft\Administrator\Page\SavesContent;
use Throwable;

defined('_JEXEC') or die;

/**
 * The content of a module in the editor. Its title, position and everything else stay in Joomla's own form.
 */
class ModuleModel extends BaseDatabaseModel implements EditableContent
{
    use SavesContent;

    public const CONTEXT = 'com_modules.module';

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    /**
     * Joomla's rule for modules, and only for those that hold a layout. There is no "Edit own" for modules.
     */
    public function canEdit(int $id): bool
    {
        $user = $this->getCurrentUser();

        return $id > 0
            && !$user->guest
            && $user->authorise('core.manage', 'com_modules')
            && $user->authorise('core.edit', self::CONTEXT . ".$id")
            && $this->module($id) !== null;
    }

    public function reservedBy(int $id): ?Conflict
    {
        $module = $this->module($id);

        return $module === null ? null : Conflict::reservation($module, (int) $this->getCurrentUser()->id);
    }

    public function contentOf(int $id): string
    {
        return (string) $this->layouts()->row($id)?->content;
    }

    public function revisionOf(int $id): string
    {
        return PageModel::contentRevision($this->contentOf($id));
    }

    public function checkout(int $id): bool
    {
        return (bool) $this->joomlaModel()->checkout($id);
    }

    public function checkin(int $id): bool
    {
        return (bool) $this->joomlaModel()->checkin($id);
    }

    public function module(int $id): ?object
    {
        $db    = $this->getDatabase();
        $type  = Layouts::MODULE;
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'title', 'checked_out', 'checked_out_time']))
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('module') . ' = :type')
            ->where($db->quoteName('client_id') . ' = 0')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':type', $type);

        return $db->setQuery($query)->loadObject();
    }

    /**
     * Gives a copy of a module the layout of the original. Whoever copies it must be allowed to edit the original,
     * because Joomla does not check that, and to save everything in it. Otherwise, the copy stays empty.
     *
     * @return  bool|null  Null if the original has no layout.
     */
    public function copyLayout(int $from, int $to): ?bool
    {
        $content = $this->contentOf($from);
        $module  = $this->module($to);

        if ($content === '' || $module === null) {
            return null;
        }

        $page = $this->canEdit($from) ? $this->check($content, '') : null;

        if ($page === null) {
            return false;
        }

        $this->remember($module, $page->toJson());

        return true;
    }

    private static function kind(): string
    {
        return 'module';
    }

    private function saveNow(int $id, string $content, string $seen): bool
    {
        $module = $this->module($id);

        if ($module === null) {
            $this->setError(Text::_('COM_BOOTCRAFT_ERROR_MODULE_NOT_FOUND'));

            return false;
        }

        $row  = $this->layouts()->row($id);
        $page = $this->isFree($this->conflictWith($module, $row, $content, $seen))
            ? $this->check($content, (string) $row?->content)
            : null;

        if ($page === null) {
            return false;
        }

        $this->remember($module, $page->toJson());
        $this->saved = ['content' => $page->toJson(), 'revision' => $this->revisionOf($id)];

        return true;
    }

    private function conflictWith(object $module, ?object $row, string $content, string $seen): ?Conflict
    {
        $reservation = Conflict::reservation($module, (int) $this->getCurrentUser()->id);

        if ($reservation !== null) {
            return $reservation;
        }

        // An answer that got lost must not look like somebody else.
        return $seen === $this->revisionOf((int) $module->id) || $row === null || $content === $row->content
            ? null
            : Conflict::by((int) $row->modified_by, $row->modified);
    }

    /**
     * Stores the layout, and keeps it as a version.
     */
    private function remember(object $module, string $content): void
    {
        $id     = (int) $module->id;
        $userId = (int) $this->getCurrentUser()->id;

        $this->layouts()->save($id, $content, $userId);

        try {
            (new PageHistory($this->getDatabase(), 'module'))
                ->add($id, $module->title, $content, $userId, Factory::getDate()->toSql());
        } catch (Throwable $e) {
            // The layout itself is saved.
            Log::add("Module $id has no new version: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');
        }

        // Extensions that keep whole pages in a cache listen to this.
        $this->cleanCache('com_modules');
    }

    private function joomlaModel(): JoomlaModel
    {
        return Factory::getApplication()->bootComponent('com_modules')->getMVCFactory()
            ->createModel('Module', 'Administrator', ['ignore_request' => true]);
    }

    private function layouts(): Layouts
    {
        return new Layouts($this->getDatabase());
    }
}
