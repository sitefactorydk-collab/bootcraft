<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Controller;

use Joomla\CMS\Router\Route;
use Sitefactory\Bootcraft\Administrator\Model\ModuleModel;

defined('_JEXEC') or die;

/**
 * The layouts of modules in the editor.
 */
class ModuleController extends AttachedController
{
    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    protected static function kind(): string
    {
        return 'module';
    }

    protected function model(): ModuleModel
    {
        return $this->getModel('Module', 'Administrator', ['ignore_request' => true]);
    }

    protected static function listUrl(): string
    {
        return Route::_('index.php?option=com_modules&view=modules&client_id=0', false);
    }
}
