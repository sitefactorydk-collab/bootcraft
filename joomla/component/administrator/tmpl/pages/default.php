<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/** @var \Sitefactory\SFPageBuilder\Administrator\View\Pages\HtmlView $this */
?>
<div class="px-4 py-5 my-5 text-center">
    <span class="fa-8x mb-4 icon-file-alt" aria-hidden="true"></span>
    <h2 class="display-5 fw-bold"><?php echo Text::_('COM_SFPAGEBUILDER_PAGES_EMPTY_TITLE'); ?></h2>
    <p class="lead mb-0"><?php echo Text::_('COM_SFPAGEBUILDER_PAGES_EMPTY_DESC'); ?></p>
</div>
