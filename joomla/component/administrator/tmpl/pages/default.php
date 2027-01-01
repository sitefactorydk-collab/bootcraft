<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Sitefactory\Bootcraft\Administrator\Controller\PageController;

/** @var \Sitefactory\Bootcraft\Administrator\View\Pages\HtmlView $this */

$this->getDocument()->getWebAssetManager()->useScript('table.columns')->useScript('multiselect');

$user      = $this->getCurrentUser();
$ordering  = $this->escape($this->state->get('list.ordering'));
$direction = $this->escape($this->state->get('list.direction'));
$languages = Multilanguage::isEnabled();
$editUrl   = 'index.php?option=com_bootcraft&task=page.edit&id=';
$sort      = static fn (string $label, string $column): string
    => HTMLHelper::_('searchtools.sort', $label, $column, $direction, $ordering);
?>
<form
    action="<?php echo Route::_('index.php?option=com_bootcraft&view=pages'); ?>"
    method="post"
    name="adminForm"
    id="adminForm"
>
    <div id="j-main-container" class="j-main-container">
        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
        <?php if ($this->items === []) : ?>
            <div class="alert alert-info">
                <span class="icon-info-circle" aria-hidden="true"></span>
                <span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
            </div>
        <?php else : ?>
            <table class="table" id="pageList">
                <caption class="visually-hidden">
                    <?php echo Text::_('COM_BOOTCRAFT_PAGES_TABLE_CAPTION'); ?>,
                    <span id="orderedBy"><?php echo Text::_('JGLOBAL_SORTED_BY'); ?> </span>,
                    <span id="filteredBy"><?php echo Text::_('JGLOBAL_FILTERED_BY'); ?></span>
                </caption>
                <thead>
                    <tr>
                        <td class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></td>
                        <th scope="col" class="w-1 text-center"><?php echo $sort('JSTATUS', 'a.published'); ?></th>
                        <th scope="col"><?php echo $sort('JGLOBAL_TITLE', 'a.title'); ?></th>
                        <th scope="col" class="w-10 d-none d-md-table-cell">
                            <?php echo $sort('JGRID_HEADING_ACCESS', 'access_level'); ?>
                        </th>
                        <?php if ($languages) : ?>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo $sort('JGRID_HEADING_LANGUAGE', 'language_title'); ?>
                            </th>
                        <?php endif; ?>
                        <?php if ($this->translations !== null) : ?>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo Text::_('COM_BOOTCRAFT_HEADING_TRANSLATIONS'); ?>
                            </th>
                        <?php endif; ?>
                        <th scope="col" class="w-10 d-none d-lg-table-cell">
                            <?php echo $sort('COM_BOOTCRAFT_HEADING_MODIFIED', 'a.modified'); ?>
                        </th>
                        <th scope="col" class="w-5 d-none d-lg-table-cell">
                            <?php echo $sort('JGRID_HEADING_ID', 'a.id'); ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->items as $i => $item) :
                        $asset      = 'com_bootcraft.page.' . (int) $item->id;
                        $title      = $this->escape($item->title);
                        $canCheckin = $user->authorise('core.manage', 'com_checkin')
                            || !$item->checked_out
                            || $item->checked_out == $user->id;
                        $canEdit    = $user->authorise('core.edit', $asset)
                            || ($user->authorise('core.edit.own', $asset) && $item->created_by == $user->id);
                        $canChange  = $user->authorise('core.edit.state', $asset) && $canCheckin;
                        ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <td class="text-center">
                                <?php echo HTMLHelper::_('grid.id', $i, $item->id, false, 'cid', 'cb', $item->title); ?>
                            </td>
                            <td class="text-center">
                                <?php echo HTMLHelper::_(
                                    'jgrid.published',
                                    $item->published,
                                    $i,
                                    'pages.',
                                    $canChange,
                                    'cb',
                                    $item->publish_up,
                                    $item->publish_down
                                ); ?>
                            </td>
                            <th scope="row" class="has-context">
                                <?php if ($item->checked_out) : ?>
                                    <?php echo HTMLHelper::_(
                                        'jgrid.checkedout',
                                        $i,
                                        $item->editor,
                                        $item->checked_out_time,
                                        'pages.',
                                        $canCheckin
                                    ); ?>
                                <?php endif; ?>
                                <?php if ($canEdit) : ?>
                                    <a
                                        href="<?php echo Route::_($editUrl . (int) $item->id); ?>"
                                        title="<?php echo Text::_('JACTION_EDIT') . ' ' . $title; ?>"
                                    ><?php echo $title; ?></a>
                                <?php else : ?>
                                    <?php echo $title; ?>
                                <?php endif; ?>
                                <div class="small break-word">
                                    <?php echo Text::sprintf('JGLOBAL_LIST_ALIAS', $this->escape($item->alias)); ?>
                                </div>
                                <?php if ($canEdit) : ?>
                                    <a
                                        class="small"
                                        href="<?php echo Route::_(PageController::getEditorUrl((int) $item->id)); ?>"
                                        aria-label="<?php echo Text::_('COM_BOOTCRAFT_LIST_BUILD') . " $title"; ?>"
                                    ><?php echo Text::_('COM_BOOTCRAFT_LIST_BUILD'); ?></a>
                                <?php endif; ?>
                            </th>
                            <td class="small d-none d-md-table-cell">
                                <?php echo $this->escape($item->access_level); ?>
                            </td>
                            <?php if ($languages) : ?>
                                <td class="small d-none d-md-table-cell">
                                    <?php echo LayoutHelper::render('joomla.content.language', $item); ?>
                                </td>
                            <?php endif; ?>
                            <?php if ($this->translations !== null) : ?>
                                <td class="small d-none d-md-table-cell">
                                    <?php foreach ($this->translations[(int) $item->id] ?? [] as $tag => $other) : ?>
                                        <a
                                            class="badge bg-secondary"
                                            href="<?php echo Route::_($editUrl . $other); ?>"
                                            aria-label="<?php echo $this->escape(Text::sprintf(
                                                'COM_BOOTCRAFT_EDIT_TRANSLATION',
                                                $item->title,
                                                $tag
                                            )); ?>"
                                        ><?php echo $this->escape($tag); ?></a>
                                    <?php endforeach; ?>
                                </td>
                            <?php endif; ?>
                            <td class="small d-none d-lg-table-cell">
                                <?php echo HTMLHelper::_('date', $item->modified, Text::_('DATE_FORMAT_LC4')); ?>
                            </td>
                            <td class="d-none d-lg-table-cell"><?php echo (int) $item->id; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php echo $this->pagination->getListFooter(); ?>
        <?php endif; ?>
        <?php echo $this->filterForm->renderControlFields(); ?>
    </div>
</form>
