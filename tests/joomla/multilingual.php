<?php

/**
 * Makes a test site multilingual, in English and Danish, for the browser tests of the language switcher.
 *
 * install-cycle.sh runs this. By hand, on a test site with Danish only, see languages.php:
 * php tests/joomla/multilingual.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

[$directory] = site($argv);
setMultilingual(true);
