<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Sitefactory\SFPageBuilder\Administrator\View\Page\HtmlView $this */

$id    = (int) $this->item->id;
$empty = "index.php?option=com_sfpagebuilder&view=page&layout=builder&tmpl=component&empty=1&id=$id";
?>
<?php if ($this->content !== null) : ?>
    <div id="sfpb-editor" data-page="<?php echo $this->escape($this->content); ?>"></div>
<?php else : ?>
    <main class="container py-5">
        <h1><?php echo Text::_('COM_SFPAGEBUILDER_DAMAGED_TITLE'); ?></h1>
        <p><?php echo Text::_('COM_SFPAGEBUILDER_DAMAGED_DESC'); ?></p>
        <label class="form-label" for="damaged"><?php echo Text::_('COM_SFPAGEBUILDER_DAMAGED_CONTENT'); ?></label>
        <textarea
            id="damaged"
            class="form-control font-monospace mb-3"
            rows="12"
            readonly
        ><?php echo $this->escape($this->item->content); ?></textarea>
        <a
            class="btn btn-primary"
            href="<?php echo Route::_($empty); ?>"
        ><?php echo Text::_('COM_SFPAGEBUILDER_DAMAGED_EMPTY'); ?></a>
        <a
            class="btn btn-secondary"
            href="<?php echo Route::_("index.php?option=com_sfpagebuilder&task=page.edit&id=$id"); ?>"
        ><?php echo Text::_('COM_SFPAGEBUILDER_EDITOR_PAGE_SETTINGS'); ?></a>
    </main>
<?php endif; ?>
