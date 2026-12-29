<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Layout\LayoutHelper;

/** @var \Sitefactory\SFPageBuilder\Administrator\View\Pages\HtmlView $this */

$displayData = [
    'textPrefix'    => 'COM_SFPAGEBUILDER_PAGES',
    'formURL'       => 'index.php?option=com_sfpagebuilder&view=pages',
    'icon'          => 'icon-file-alt',
    'controlFields' => $this->filterForm->renderControlFields(),
];

if ($this->getCurrentUser()->authorise('core.create', 'com_sfpagebuilder')) {
    $displayData['createURL'] = 'index.php?option=com_sfpagebuilder&task=page.add';
}

echo LayoutHelper::render('joomla.content.emptystate', $displayData);
