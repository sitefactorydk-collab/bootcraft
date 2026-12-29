<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Site\Controller;

use Joomla\CMS\MVC\Controller\BaseController;

defined('_JEXEC') or die;

/**
 * Shows a page to visitors.
 */
class DisplayController extends BaseController
{
    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    /**
     * @var string
     */
    protected $default_view = 'page';
}
