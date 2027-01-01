<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Table;

use Joomla\CMS\Access\Rules;
use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Asset;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\CurrentUserInterface;
use Joomla\CMS\User\CurrentUserTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\DispatcherInterface;
use RuntimeException;
use Sitefactory\Bootcraft\Administrator\Page\PageHistory;

defined('_JEXEC') or die;

/**
 * One page. PageModel checks the content before it gets here.
 */
class PageTable extends Table implements CurrentUserInterface
{
    use CurrentUserTrait;

    /**
     * @var bool
     */
    protected $_supportNullValue = true;

    public function __construct(DatabaseInterface $db, ?DispatcherInterface $dispatcher = null)
    {
        $this->typeAlias = 'com_bootcraft.page';

        parent::__construct('#__bootcraft_pages', 'id', $db, $dispatcher);
    }

    /**
     * @param   array|object  $src     The values.
     * @param   array|string  $ignore  Columns to leave out.
     */
    public function bind($src, $ignore = []): bool
    {
        if (is_array($src) && is_array($src['rules'] ?? null)) {
            $this->setRules(new Rules($src['rules']));
        }

        return parent::bind($src, $ignore);
    }

    /**
     * @throws RuntimeException
     */
    public function check(): bool
    {
        parent::check();

        $this->title = trim((string) $this->title);

        if ($this->title === '') {
            throw new RuntimeException(Text::_('COM_BOOTCRAFT_ERROR_TITLE_MISSING'));
        }

        $this->language = $this->language ?: '*';
        $this->metadesc = (string) $this->metadesc;
        $this->robots   = (string) $this->robots;
        $this->access   = (int) $this->access ?: 1;

        // An empty date field means "no limit".
        $this->publish_up   = $this->publish_up ?: null;
        $this->publish_down = $this->publish_down ?: null;

        if ($this->publish_up !== null && $this->publish_down !== null && $this->publish_down < $this->publish_up) {
            throw new RuntimeException(Text::_('JGLOBAL_START_PUBLISH_AFTER_FINISH'));
        }

        $this->checkAlias();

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
     * @param   mixed  $pk  The id, or null for this page.
     */
    public function delete($pk = null): bool
    {
        $id        = (int) ($pk ?? $this->id);
        $isDeleted = parent::delete($pk);

        if ($isDeleted) {
            (new PageHistory($this->getDatabase()))->forget($id);
        }

        return $isDeleted;
    }

    protected function _getAssetName(): string
    {
        return 'com_bootcraft.page.' . (int) $this->id;
    }

    protected function _getAssetTitle(): string
    {
        return (string) $this->title;
    }

    /**
     * @param   Table|null  $table  Not used.
     * @param   int|null    $id     Not used.
     */
    protected function _getAssetParentId(?Table $table = null, $id = null): int
    {
        $asset = new Asset($this->getDatabase(), $this->getDispatcher());

        return $asset->loadByName('com_bootcraft') ? (int) $asset->id : parent::_getAssetParentId($table, $id);
    }

    /**
     * An alias that somebody typed must be free. One that is made from the title gets a number if needed.
     */
    private function checkAlias(): void
    {
        $typed = trim((string) $this->alias) !== '';
        $alias = ApplicationHelper::stringURLSafe($typed ? $this->alias : $this->title, $this->language);

        if (trim($alias, '-') === '') {
            $alias = Factory::getDate()->format('Y-m-d-H-i-s');
        }

        $this->alias = $alias;

        for ($number = 2; ($other = $this->pageWithSameAlias()) !== null; $number++) {
            if ($typed) {
                throw new RuntimeException(Text::sprintf(
                    $other->published == -2
                        ? 'COM_BOOTCRAFT_ERROR_ALIAS_USED_TRASHED'
                        : 'COM_BOOTCRAFT_ERROR_ALIAS_USED',
                    htmlspecialchars($other->title, ENT_QUOTES, 'UTF-8')
                ));
            }

            $this->alias = "$alias-$number";
        }
    }

    /**
     * Whether a new page can have this alias.
     */
    public function isFree(string $alias, string $language): bool
    {
        $this->reset();
        $this->id       = 0;
        $this->alias    = ApplicationHelper::stringURLSafe($alias, $language);
        $this->language = $language;

        return $this->alias !== '' && $this->pageWithSameAlias() === null;
    }

    /**
     * Two languages may use the same alias. A page for all languages shares it with none.
     */
    private function pageWithSameAlias(): ?object
    {
        $db    = $this->getDatabase();
        $id    = (int) $this->id;
        $query = $db->createQuery()
            ->select($db->quoteName(['title', 'published']))
            ->from($db->quoteName('#__bootcraft_pages'))
            ->where($db->quoteName('alias') . ' = :alias')
            ->where($db->quoteName('id') . ' != :id')
            ->bind(':alias', $this->alias)
            ->bind(':id', $id, ParameterType::INTEGER);

        if ($this->language !== '*') {
            $query->whereIn($db->quoteName('language'), ['*', $this->language], ParameterType::STRING);
        }

        return $db->setQuery($query, 0, 1)->loadObject();
    }
}
