<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Model;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\ParameterType;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Mcp\Refused;

defined('_JEXEC') or die;

/**
 * Sections that were saved to be used on other pages. Everybody who works on pages shares them. Each one is stored as a
 * page with one section, so it is checked, migrated and shown like any other page.
 */
class LibraryModel extends BaseDatabaseModel
{
    private const TABLE = '#__bootcraft_sections';

    private const MAX_TITLE = 100;

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    /**
     * Whether the user works on pages at all. Sections may come from pages that nobody else can see yet.
     */
    public function mayUse(): bool
    {
        return $this->may('core.edit') || $this->may('core.edit.own') || $this->may('core.create');
    }

    /**
     * Who may create pages may also save sections.
     */
    public function mayAdd(): bool
    {
        return $this->may('core.create');
    }

    /**
     * @return  list<array{id: string, title: string, date: string, by: string, mayDelete: bool}>
     */
    public function all(): array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['s.id', 's.title', 's.created', 's.created_by', 'u.name']))
            ->from($db->quoteName(self::TABLE, 's'))
            ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = '
                . $db->quoteName('s.created_by'))
            ->order($db->quoteName('s.title') . ', ' . $db->quoteName('s.id'));

        return array_map(fn (object $row): array => [
            'id'        => (string) $row->id,
            'title'     => $row->title,
            'date'      => Factory::getDate($row->created)->toISO8601(),
            'by'        => (string) $row->name,
            'mayDelete' => $this->mayDelete($row),
        ], $db->setQuery($query)->loadObjectList());
    }

    /**
     * @throws Refused
     * @throws InvalidPage
     */
    public function read(int $id): Page
    {
        return $this->component()->getPageReader()->readStored($this->row($id)->content);
    }

    /**
     * @param   string  $content  A page with nothing but the section.
     *
     * @return  int  The id of the section.
     *
     * @throws  Refused
     * @throws  InvalidPage
     */
    public function add(string $title, string $content): int
    {
        if (!$this->mayAdd()) {
            throw new Refused(Text::_('COM_BOOTCRAFT_LIBRARY_ERROR_NOT_ALLOWED'));
        }

        $title = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $title));

        if ($title === '' || mb_strlen($title) > self::MAX_TITLE) {
            throw new Refused(Text::sprintf('COM_BOOTCRAFT_LIBRARY_ERROR_TITLE', self::MAX_TITLE));
        }

        $page = $this->component()->getPageReader()->read(
            $content,
            null,
            ComponentHelper::filterText(...),
            (bool) $this->may(PageModel::HTML)
        );

        if (count($page->root) !== 1) {
            throw new Refused(Text::_('COM_BOOTCRAFT_LIBRARY_ERROR_ONE_SECTION'));
        }

        $row = (object) [
            'title'      => $title,
            'content'    => $page->toJson(),
            'created'    => Factory::getDate()->toSql(),
            'created_by' => (int) $this->getCurrentUser()->id,
        ];
        $this->getDatabase()->insertObject(self::TABLE, $row, 'id');

        return (int) $row->id;
    }

    /**
     * Pages that use the section have their own copy and stay as they are.
     *
     * @throws Refused
     */
    public function remove(int $id): void
    {
        if (!$this->mayDelete($this->row($id))) {
            throw new Refused(Text::_('COM_BOOTCRAFT_LIBRARY_ERROR_NOT_ALLOWED'));
        }

        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->delete($db->quoteName(self::TABLE))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * Own sections, or with the permission to delete also those of others.
     */
    private function mayDelete(object $row): bool
    {
        return $this->may('core.delete')
            || ($this->mayAdd() && (int) $row->created_by === (int) $this->getCurrentUser()->id);
    }

    /**
     * @throws Refused
     */
    private function row(int $id): object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['content', 'created_by']))
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject()
            ?? throw new Refused(Text::_('COM_BOOTCRAFT_LIBRARY_ERROR_NOT_FOUND'));
    }

    private function may(string $action): bool
    {
        return (bool) $this->getCurrentUser()->authorise($action, $this->option);
    }

    private function component(): BootcraftComponent
    {
        return Factory::getApplication()->bootComponent('com_bootcraft');
    }
}
