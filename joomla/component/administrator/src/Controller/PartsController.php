<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Controller;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Input\Input;

defined('_JEXEC') or die;

/**
 * Publishes, unpublishes, trashes, deletes and checks in headers and footers from the list. AdminController checks the
 * form token.
 */
class PartsController extends AdminController
{
    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    /**
     * @var string
     */
    protected $text_prefix = 'COM_BOOTCRAFT_PARTS';

    public function __construct(
        $config = [],
        ?MVCFactoryInterface $factory = null,
        ?CMSApplicationInterface $app = null,
        ?Input $input = null
    ) {
        parent::__construct($config, $factory, $app, $input);

        // There is no archive and no order.
        foreach (['archive', 'report', 'orderup', 'orderdown', 'reorder', 'saveorder', 'saveOrderAjax'] as $task) {
            $this->unregisterTask($task);
        }
    }

    /**
     * @param   string  $name    The model name.
     * @param   string  $prefix  The model prefix.
     * @param   array   $config  Configuration for the model.
     */
    public function getModel($name = 'Part', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }
}
