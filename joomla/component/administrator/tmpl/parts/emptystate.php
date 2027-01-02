<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Sitefactory\Bootcraft\Administrator\View\Parts\HtmlView $this */
?>
<form
    action="<?php echo Route::_('index.php?option=com_bootcraft&view=parts'); ?>"
    method="post"
    name="adminForm"
    id="adminForm"
>
    <div class="px-4 py-5 my-5 text-center">
        <span class="fa-8x mb-4 icon-window-maximize" aria-hidden="true"></span>
        <h1 class="display-5 fw-bold"><?php echo Text::_('COM_BOOTCRAFT_PARTS_EMPTYSTATE_TITLE'); ?></h1>
        <div class="col-lg-6 mx-auto">
            <p class="lead mb-4"><?php echo Text::_('COM_BOOTCRAFT_PARTS_EMPTYSTATE_CONTENT'); ?></p>
            <div class="d-grid gap-2 d-sm-flex justify-content-sm-center">
                <?php foreach ($this::ADD as $kind => $text) : ?>
                    <a class="btn btn-primary btn-lg px-4" href="<?php echo $this->addUrl($kind); ?>">
                        <?php echo Text::_($text); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php echo $this->filterForm->renderControlFields(); ?>
</form>
