<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Controller;

use Joomla\CMS\MVC\Controller\BaseController;

defined('_JEXEC') or die;

/**
 * Shows the administration screens. Joomla's dispatcher checks core.manage before this runs.
 */
class DisplayController extends BaseController
{
    /**
     * Set explicitly, because Joomla cannot work it out from our namespace.
     *
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    /**
     * @var string
     */
    protected $default_view = 'pages';
}
