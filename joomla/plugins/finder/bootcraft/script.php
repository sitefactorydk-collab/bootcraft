<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\CMS\Log\Log;
use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Component\Finder\Administrator\Indexer\Taxonomy;
use Joomla\Database\DatabaseInterface;

/**
 * Joomla installs plugins switched off. This one is switched on once, like Joomla's own plugins for Smart Search. If an
 * administrator switches it off, it stays off.
 */
class PlgFinderBootcraftInstallerScript extends InstallerScript
{
    public function postflight(string $type, InstallerAdapter $parent): void
    {
        if ($type !== 'install') {
            return;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('finder'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('bootcraft'));
        $db->setQuery($query)->execute();
    }

    /**
     * Otherwise, visitors would still find the pages, and get an error.
     */
    public function uninstall(InstallerAdapter $parent): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        try {
            $query   = $db->createQuery()
                ->select($db->quoteName('link_id'))
                ->from($db->quoteName('#__finder_links'))
                ->where($db->quoteName('url') . ' LIKE ' . $db->quote('index.php?option=com\\_bootcraft&%'));
            $indexer = new Indexer($db);

            foreach ($db->setQuery($query)->loadColumn() as $link) {
                $indexer->remove((int) $link);
            }

            Taxonomy::removeOrphanNodes();
        } catch (Throwable $e) {
            // The index can also be cleared by hand. Everything else must still be uninstalled.
            Log::add("The pages are still in Smart Search: {$e->getMessage()}", Log::WARNING, 'jerror');
        }
    }
}
