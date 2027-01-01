<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

/** @var \Sitefactory\Bootcraft\Administrator\View\Page\HtmlView $this */

$this->getDocument()->getWebAssetManager()->useScript('keepalive')->useScript('form.validate');

$id    = (int) $this->item->id;
// Joomla's screen "Multilingual Associations" shows this form in a frame.
$frame = Factory::getApplication()->getInput()->getCmd('tmpl') === 'component' ? '&tmpl=component' : '';
$title = Text::_($id ? 'COM_BOOTCRAFT_PAGE_EDIT_TITLE' : 'COM_BOOTCRAFT_PAGE_NEW_TITLE');
?>
<form
    action="<?php echo Route::_('index.php?option=com_bootcraft&layout=edit' . $frame . '&id=' . $id); ?>"
    method="post"
    name="adminForm"
    id="page-form"
    aria-label="<?php echo $this->escape($title); ?>"
    class="form-validate"
>
    <?php echo LayoutHelper::render('joomla.edit.title_alias', $this); ?>

    <div class="main-card">
        <?php echo HTMLHelper::_(
            'uitab.startTabSet',
            'pageTab',
            ['active' => 'content', 'recall' => true, 'breakpoint' => 768]
        ); ?>

        <?php echo HTMLHelper::_('uitab.addTab', 'pageTab', 'content', Text::_('COM_BOOTCRAFT_TAB_CONTENT')); ?>
        <div class="row">
            <div class="col-lg-9">
                <fieldset class="options-form">
                    <legend><?php echo Text::_('COM_BOOTCRAFT_CONTENT_LEGEND'); ?></legend>
                    <p><?php echo Text::_('COM_BOOTCRAFT_CONTENT_DESC'); ?></p>
                    <joomla-toolbar-button task="page.build" form="#page-form" form-validation>
                        <button type="button" class="btn btn-primary">
                            <?php echo Text::_('COM_BOOTCRAFT_TOOLBAR_BUILD'); ?>
                        </button>
                    </joomla-toolbar-button>
                </fieldset>
            </div>
            <div class="col-lg-3"><?php echo LayoutHelper::render('joomla.edit.global', $this); ?></div>
        </div>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>

        <?php echo HTMLHelper::_('uitab.addTab', 'pageTab', 'publishing', Text::_('JGLOBAL_FIELDSET_PUBLISHING')); ?>
        <div class="row">
            <div class="col-md-6">
                <fieldset class="options-form">
                    <legend><?php echo Text::_('JGLOBAL_FIELDSET_PUBLISHING'); ?></legend>
                    <?php echo $this->form->renderFieldset('publishing'); ?>
                </fieldset>
            </div>
            <div class="col-md-6">
                <fieldset class="options-form">
                    <legend><?php echo Text::_('JGLOBAL_FIELDSET_METADATA_OPTIONS'); ?></legend>
                    <?php echo $this->form->renderFieldset('metadata'); ?>
                </fieldset>
            </div>
        </div>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>

        <?php if ($this->form->getFieldset('item_associations') !== []) : ?>
            <?php echo HTMLHelper::_(
                'uitab.addTab',
                'pageTab',
                'associations',
                Text::_('JGLOBAL_FIELDSET_ASSOCIATIONS')
            ); ?>
            <fieldset id="fieldset-associations" class="options-form">
                <legend><?php echo Text::_('JGLOBAL_FIELDSET_ASSOCIATIONS'); ?></legend>
                <p><?php echo Text::_('COM_BOOTCRAFT_ASSOCIATIONS_DESC'); ?></p>
                <?php echo $this->form->renderFieldset('item_associations'); ?>
            </fieldset>
            <?php echo HTMLHelper::_('uitab.endTab'); ?>
        <?php endif; ?>

        <?php if ($this->getCurrentUser()->authorise('core.admin', 'com_bootcraft')) : ?>
            <?php echo HTMLHelper::_('uitab.addTab', 'pageTab', 'permissions', Text::_('JCONFIG_PERMISSIONS_LABEL')); ?>
            <fieldset class="options-form">
                <legend><?php echo Text::_('JCONFIG_PERMISSIONS_LABEL'); ?></legend>
                <?php echo $this->form->getInput('rules'); ?>
            </fieldset>
            <?php echo HTMLHelper::_('uitab.endTab'); ?>
        <?php endif; ?>

        <?php echo HTMLHelper::_('uitab.endTabSet'); ?>
    </div>

    <?php echo $this->form->getInput('id'); ?>
    <?php echo $this->form->getInput('seenSettings'); ?>
    <?php echo $this->form->renderControlFields(); ?>
</form>
