<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Sitefactory\Bootcraft\Administrator\View\Part\HtmlView $this */

$id       = (int) $this->item->id;
$empty    = "index.php?option=com_bootcraft&view=part&layout=builder&tmpl=component&empty=1&id=$id";
$settings = "index.php?option=com_bootcraft&task=part.edit&id=$id";
?>
<?php if ($this->content !== null) : ?>
    <div id="bootcraft-editor" data-page="<?php echo $this->escape($this->content); ?>"></div>
<?php else : ?>
    <main class="container py-5">
        <h1><?php echo $this->escape($this->item->title); ?></h1>
        <p><?php echo Text::_('COM_BOOTCRAFT_PARTS_DAMAGED'); ?></p>
        <a class="btn btn-primary" href="<?php echo Route::_($empty); ?>">
            <?php echo Text::_('COM_BOOTCRAFT_DAMAGED_EMPTY'); ?>
        </a>
        <a class="btn btn-secondary" href="<?php echo Route::_($settings); ?>">
            <?php echo Text::_('COM_BOOTCRAFT_EDITOR_PART_SETTINGS'); ?>
        </a>
    </main>
<?php endif; ?>
