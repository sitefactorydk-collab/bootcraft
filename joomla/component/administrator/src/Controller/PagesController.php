<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Controller;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Input\Input;

defined('_JEXEC') or die;

/**
 * Publishes, unpublishes, trashes, deletes and checks in pages from the list. AdminController checks the form token.
 */
class PagesController extends AdminController
{
    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    /**
     * @var string
     */
    protected $text_prefix = 'COM_SFPAGEBUILDER_PAGES';

    public function __construct(
        $config = [],
        ?MVCFactoryInterface $factory = null,
        ?CMSApplicationInterface $app = null,
        ?Input $input = null
    ) {
        parent::__construct($config, $factory, $app, $input);

        // Pages have no archive and no order.
        foreach (['archive', 'report', 'orderup', 'orderdown', 'reorder', 'saveorder', 'saveOrderAjax'] as $task) {
            $this->unregisterTask($task);
        }
    }

    /**
     * @param   string  $name    The model name.
     * @param   string  $prefix  The model prefix.
     * @param   array   $config  Configuration for the model.
     */
    public function getModel($name = 'Page', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }
}
