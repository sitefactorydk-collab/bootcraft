<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Model;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use Sitefactory\SFPageBuilder\Elements\Design;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Mcp\Refused;

defined('_JEXEC') or die;

/**
 * The global colours and fonts of the website. They are one record, because they are always read and saved together.
 */
class DesignModel extends BaseDatabaseModel
{
    /** Changing them changes published pages, so editing pages is not enough. */
    public const EDIT = 'design.edit';

    private const TABLE = '#__sfpagebuilder_settings';

    private const NAME = 'design';

    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    /**
     * For everybody, also for visitors. Colours that cannot be read must not take the page down with them.
     */
    public static function read(DatabaseInterface $db): Design
    {
        $row = self::row($db);

        try {
            return $row === null ? Design::empty() : Design::fromJson($row->value);
        } catch (InvalidPage $e) {
            Log::add("The global colours and fonts are damaged: {$e->getMessage()}", Log::ERROR, 'com_sfpagebuilder');

            return Design::empty();
        }
    }

    public function mayChange(): bool
    {
        return (bool) $this->getCurrentUser()->authorise(self::EDIT, 'com_sfpagebuilder');
    }

    /**
     * @return array{design: array<string, mixed>, css: string, revision: string} For the editor.
     */
    public function describe(): array
    {
        $design = self::read($this->getDatabase());

        return [
            'design'   => $design->toArray(),
            'css'      => $design->css(),
            'revision' => self::row($this->getDatabase())->revision ?? '',
        ];
    }

    /**
     * @param string $revision The one that the user has seen, so that nobody overwrites what somebody else has saved.
     *
     * @return array{design: array<string, mixed>, css: string, revision: string}
     *
     * @throws InvalidPage
     * @throws Refused
     */
    public function save(string $json, string $revision): array
    {
        if (!$this->mayChange()) {
            throw new Refused(Text::_('COM_SFPAGEBUILDER_DESIGN_ERROR_NOT_ALLOWED'));
        }

        $design = Design::fromJson($json);

        if ((self::row($this->getDatabase())->revision ?? '') !== $revision) {
            throw new Refused(Text::_('COM_SFPAGEBUILDER_DESIGN_ERROR_CHANGED'));
        }

        if ($design->revision() !== $revision) {
            $this->write($design, $revision);
            // Pages that are kept in a cache still have the old colours.
            $this->cleanCache('com_sfpagebuilder');
            $this->cleanCache('page');
        }

        return $this->describe();
    }

    private function write(Design $design, string $before): void
    {
        $db  = $this->getDatabase();
        $row = (object) [
            'name'        => self::NAME,
            'value'       => $design->toJson(),
            'revision'    => $design->revision(),
            'modified'    => Factory::getDate()->toSql(),
            'modified_by' => (int) $this->getCurrentUser()->id,
        ];

        if ($before === '') {
            try {
                $db->insertObject(self::TABLE, $row);
            } catch (ExecutionFailureException) {
                // Somebody else was faster.
                throw new Refused(Text::_('COM_SFPAGEBUILDER_DESIGN_ERROR_CHANGED'));
            }

            return;
        }

        $query = $db->createQuery()
            ->update($db->quoteName(self::TABLE))
            ->set($db->quoteName('value') . ' = :value')
            ->set($db->quoteName('revision') . ' = :revision')
            ->set($db->quoteName('modified') . ' = :modified')
            ->set($db->quoteName('modified_by') . ' = :user')
            ->where($db->quoteName('name') . ' = :name')
            // Somebody could save at the same moment.
            ->where($db->quoteName('revision') . ' = :before')
            ->bind(':value', $row->value)
            ->bind(':revision', $row->revision)
            ->bind(':modified', $row->modified)
            ->bind(':user', $row->modified_by, ParameterType::INTEGER)
            ->bind(':name', $row->name)
            ->bind(':before', $before);
        $db->setQuery($query)->execute();

        if ($db->getAffectedRows() !== 1) {
            throw new Refused(Text::_('COM_SFPAGEBUILDER_DESIGN_ERROR_CHANGED'));
        }
    }

    private static function row(DatabaseInterface $db): ?object
    {
        $name  = self::NAME;
        $query = $db->createQuery()
            ->select($db->quoteName(['value', 'revision']))
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('name') . ' = :name')
            ->bind(':name', $name);

        return $db->setQuery($query)->loadObject();
    }
}
