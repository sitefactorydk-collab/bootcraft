<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Installer\InstallerScript;

/**
 * Stops the installation on unsupported PHP or Joomla versions, and stops downgrades.
 */
class Pkg_SfpagebuilderInstallerScript extends InstallerScript
{
    protected $minimumPhp = '8.1';

    protected $minimumJoomla = '5.4';

    protected $allowDowngrades = false;
}
