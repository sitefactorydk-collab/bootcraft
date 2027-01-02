<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

/** @var \Sitefactory\Bootcraft\Administrator\View\Part\HtmlView $this */

$this->getDocument()->getWebAssetManager()->useScript('keepalive')->useScript('form.validate');
?>
<form
    action="<?php echo Route::_('index.php?option=com_bootcraft&layout=edit&id=' . (int) $this->item->id); ?>"
    method="post"
    name="adminForm"
    id="part-form"
    aria-label="<?php echo $this->escape($this->title()); ?>"
    class="form-validate"
>
    <?php echo LayoutHelper::render('joomla.edit.title_alias', $this); ?>

    <div class="main-card p-3">
        <div class="row">
            <div class="col-lg-8">
                <fieldset class="options-form">
                    <legend><?php echo Text::_('COM_BOOTCRAFT_PARTS_WHERE'); ?></legend>
                    <?php echo $this->form->renderFieldset('where'); ?>
                </fieldset>
                <fieldset class="options-form">
                    <legend><?php echo Text::_('COM_BOOTCRAFT_PARTS_CONTENT'); ?></legend>
                    <p><?php echo Text::_('COM_BOOTCRAFT_PARTS_CONTENT_DESC'); ?></p>
                    <joomla-toolbar-button task="part.build" form="#part-form" form-validation>
                        <button type="button" class="btn btn-primary">
                            <?php echo Text::_('COM_BOOTCRAFT_PARTS_BUILD'); ?>
                        </button>
                    </joomla-toolbar-button>
                </fieldset>
            </div>
            <div class="col-lg-4 form-vertical"><?php echo $this->form->renderFieldset('publishing'); ?></div>
        </div>
    </div>

    <?php echo $this->form->getInput('id'); ?>
    <?php echo $this->form->getInput('kind'); ?>
    <?php echo $this->form->renderControlFields(); ?>
</form>
