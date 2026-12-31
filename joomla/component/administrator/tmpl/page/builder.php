<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Sitefactory\Bootcraft\Administrator\View\Page\HtmlView $this */

$id    = (int) $this->item->id;
$empty = "index.php?option=com_bootcraft&view=page&layout=builder&tmpl=component&empty=1&id=$id";
?>
<?php if ($this->content !== null) : ?>
    <div id="bootcraft-editor" data-page="<?php echo $this->escape($this->content); ?>"></div>
<?php else : ?>
    <main class="container py-5">
        <h1><?php echo Text::_('COM_BOOTCRAFT_DAMAGED_TITLE'); ?></h1>
        <p><?php echo Text::_('COM_BOOTCRAFT_DAMAGED_DESC'); ?></p>
        <label class="form-label" for="damaged"><?php echo Text::_('COM_BOOTCRAFT_DAMAGED_CONTENT'); ?></label>
        <textarea
            id="damaged"
            class="form-control font-monospace mb-3"
            rows="12"
            readonly
        ><?php echo $this->escape($this->item->content); ?></textarea>
        <a
            class="btn btn-primary"
            href="<?php echo Route::_($empty); ?>"
        ><?php echo Text::_('COM_BOOTCRAFT_DAMAGED_EMPTY'); ?></a>
        <a
            class="btn btn-secondary"
            href="<?php echo Route::_("index.php?option=com_bootcraft&task=page.edit&id=$id"); ?>"
        ><?php echo Text::_('COM_BOOTCRAFT_EDITOR_PAGE_SETTINGS'); ?></a>
    </main>
<?php endif; ?>
