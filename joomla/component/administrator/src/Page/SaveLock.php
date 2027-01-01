<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Page;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

defined('_JEXEC') or die;

/**
 * Nobody else can save the same thing while this runs. Otherwise, two people could save at the same moment, and both
 * would see that nothing has changed.
 *
 * A transaction would not do: Joomla locks the table of permissions while it saves, and that ends a transaction.
 */
final class SaveLock
{
    /** How many seconds to wait while the same thing is being saved by somebody else. */
    private const MAX_WAIT = 10;

    /**
     * @param   string            $name  Names what is being saved.
     * @param   callable(): bool  $do
     *
     * @return  bool|null  What it returns, or null if somebody else took too long.
     */
    public static function run(DatabaseInterface $db, string $name, callable $do): ?bool
    {
        // The server may have other databases with other websites.
        $name = $db->quote('bootcraft-' . md5(Factory::getApplication()->get('db') . $db->getPrefix() . $name));

        if ((int) $db->setQuery("SELECT GET_LOCK($name, " . self::MAX_WAIT . ')')->loadResult() !== 1) {
            return null;
        }

        try {
            return $do();
        } finally {
            $db->setQuery("SELECT RELEASE_LOCK($name)")->loadResult();
        }
    }
}
