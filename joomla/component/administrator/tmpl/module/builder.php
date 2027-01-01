<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Sitefactory\Bootcraft\Administrator\Controller\ModuleController;

/** @var \Sitefactory\Bootcraft\Administrator\View\Module\HtmlView $this */

$empty = Route::_(ModuleController::getScreenUrl((int) $this->module->id) . '&empty=1');
?>
<?php if ($this->content !== null) : ?>
    <div id="bootcraft-editor" data-page="<?php echo $this->escape($this->content); ?>"></div>
<?php else : ?>
    <main class="container py-5">
        <h1><?php echo $this->escape($this->module->title); ?></h1>
        <p><?php echo Text::_('COM_BOOTCRAFT_MODULE_DAMAGED'); ?></p>
        <a class="btn btn-primary" href="<?php echo $empty; ?>">
            <?php echo Text::_('COM_BOOTCRAFT_DAMAGED_EMPTY'); ?>
        </a>
        <a class="btn btn-secondary" href="<?php echo $this->escape($this->settingsUrl()); ?>">
            <?php echo Text::_('COM_BOOTCRAFT_MODULE_BACK'); ?>
        </a>
    </main>
<?php endif; ?>
