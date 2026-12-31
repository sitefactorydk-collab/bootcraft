<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Dispatcher;

use Joomla\CMS\Dispatcher\ComponentDispatcher;

defined('_JEXEC') or die;

class Dispatcher extends ComponentDispatcher
{
    /**
     * Joomla cannot derive it from our namespace, and also needs it to check who may open the component.
     *
     * @var string
     */
    protected $option = 'com_bootcraft';

    /**
     * A translation that somebody installs is in Joomla's own language folder. Joomla then leaves out our folder, and
     * would show the keys of all texts that the translation does not have, for example after an update.
     */
    protected function loadLanguage()
    {
        $language = $this->app->getLanguage();
        $language->load($this->option, JPATH_BASE . '/components/' . $this->option);
        $language->load($this->option, JPATH_BASE);
    }
}
