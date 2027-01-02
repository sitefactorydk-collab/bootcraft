<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Table;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\CurrentUserInterface;
use Joomla\CMS\User\CurrentUserTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\DispatcherInterface;
use RuntimeException;
use Sitefactory\Bootcraft\Administrator\Page\PageHistory;
use Sitefactory\Bootcraft\Administrator\Part\PartRules;
use Sitefactory\Bootcraft\Administrator\Part\Parts;

defined('_JEXEC') or die;

/**
 * One header or footer. PartModel checks the content before it gets here.
 */
class PartTable extends Table implements CurrentUserInterface
{
    use CurrentUserTrait;

    /**
     * @var bool
     */
    protected $_supportNullValue = true;

    public function __construct(DatabaseInterface $db, ?DispatcherInterface $dispatcher = null)
    {
        $this->typeAlias = 'com_bootcraft.part';

        parent::__construct(Parts::TABLE, 'id', $db, $dispatcher);
    }

    /**
     * @throws RuntimeException
     */
    public function check(): bool
    {
        parent::check();

        $this->title      = trim((string) $this->title);
        $this->language   = $this->language ?: '*';
        $this->assignment = (string) $this->assignment ?: PartRules::EVERYWHERE;
        $this->menu_items = (string) $this->menu_items ?: '[]';
        $this->position   = trim((string) $this->position);
        // Only a header can stay at the top.
        $this->sticky     = ($this->kind === Parts::HEADER ? (string) $this->sticky : '') ?: Parts::NOT_STICKY;

        if ($this->title === '') {
            throw new RuntimeException(Text::_('COM_BOOTCRAFT_ERROR_TITLE_MISSING'));
        }

        if (
            !in_array($this->kind, Parts::KINDS, true)
            || !in_array($this->assignment, PartRules::ALL, true)
            || !in_array($this->sticky, Parts::STICKY, true)
        ) {
            throw new RuntimeException(Text::_('JGLOBAL_VALIDATION_FORM_FAILED'));
        }

        // Joomla's rule for lists does not know options that come from the templates.
        if (!preg_match('/^[\p{L}\p{N}_. -]{1,50}$/Du', $this->position)) {
            throw new RuntimeException(Text::_('COM_BOOTCRAFT_PARTS_ERROR_POSITION'));
        }

        if ($this->assignment === PartRules::EVERYWHERE) {
            $this->menu_items = '[]';
        } elseif (PartRules::menuItems($this->menu_items) === []) {
            throw new RuntimeException(Text::_('COM_BOOTCRAFT_PARTS_ERROR_MENU_ITEMS'));
        }

        return true;
    }

    /**
     * @param   bool  $updateNulls  Whether to store empty dates.
     */
    public function store($updateNulls = true): bool
    {
        $now  = Factory::getDate()->toSql();
        $user = (int) $this->getCurrentUser()->id;

        if (!$this->id) {
            $this->created    = $now;
            $this->created_by = $user;
        }

        $this->modified    = $now;
        $this->modified_by = $user;

        return parent::store($updateNulls);
    }

    /**
     * @param   mixed  $pk  The id, or null for this one.
     */
    public function delete($pk = null): bool
    {
        $id        = (int) ($pk ?? $this->id);
        $isDeleted = parent::delete($pk);

        if ($isDeleted) {
            (new PageHistory($this->getDatabase(), 'part'))->forget($id);
        }

        return $isDeleted;
    }
}
