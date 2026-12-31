<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Layout\LayoutHelper;

/** @var \Sitefactory\Bootcraft\Administrator\View\Pages\HtmlView $this */

$displayData = [
    'textPrefix'    => 'COM_BOOTCRAFT_PAGES',
    'formURL'       => 'index.php?option=com_bootcraft&view=pages',
    'icon'          => 'icon-file-alt',
    'controlFields' => $this->filterForm->renderControlFields(),
];

if ($this->getCurrentUser()->authorise('core.create', 'com_bootcraft')) {
    $displayData['createURL'] = 'index.php?option=com_bootcraft&task=page.add';
}

echo LayoutHelper::render('joomla.content.emptystate', $displayData);
