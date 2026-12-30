<?php

/**
 * @package    Example FAQ
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\Database\DatabaseInterface;

/**
 * Joomla installs plugins switched off. This one is switched on once, so that the element is there right away.
 */
class PlgSfpagebuilderExamplefaqInstallerScript extends InstallerScript
{
    protected $minimumPhp = '8.1';

    protected $minimumJoomla = '5.4';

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
            ->where($db->quoteName('folder') . ' = ' . $db->quote('sfpagebuilder'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('examplefaq'));
        $db->setQuery($query)->execute();
    }
}
