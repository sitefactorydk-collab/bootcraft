<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Controller;

use Joomla\CMS\MVC\Controller\FormController;

defined('_JEXEC') or die;

/**
 * Opens, saves and closes one page. FormController checks the form token.
 */
class PageController extends FormController
{
    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    /**
     * @param   array   $data  The page.
     * @param   string  $key   The name of its key.
     */
    protected function allowEdit($data = [], $key = 'id'): bool
    {
        return $this->getModel()->canEdit((int) ($data[$key] ?? 0));
    }
}
