<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Sitefactory\Bootcraft\Administrator\View\Article\HtmlView $this */

$form    = Route::_('index.php?option=com_content&task=article.edit&id=' . (int) $this->article->id);
$hasText = $this->beginnings['text'] !== null;
$lost    = implode(', ', array_map(static fn (string $tag): string => "<$tag>", $this->beginnings['lost']));
?>
<?php if ($this->content !== null) : ?>
    <div id="bootcraft-editor" data-page="<?php echo $this->escape($this->content); ?>"></div>
<?php else : ?>
    <main class="container py-5">
        <h1><?php echo $this->escape($this->article->title); ?></h1>
        <?php if ($this->isDamaged) : ?>
            <p><?php echo Text::_('COM_BOOTCRAFT_ARTICLE_DAMAGED'); ?></p>
        <?php elseif ($this->beginnings['layout'] !== null) : ?>
            <p><?php echo Text::_('COM_BOOTCRAFT_ARTICLE_TEXT_CHANGED'); ?></p>
        <?php endif; ?>
        <?php if ($lost !== '') : ?>
            <p><?php echo Text::sprintf('COM_BOOTCRAFT_ARTICLE_LOST', $this->escape($lost)); ?></p>
        <?php endif; ?>
        <p><?php echo Text::_('COM_BOOTCRAFT_ARTICLE_UNTIL_SAVED'); ?></p>
        <?php if ($hasText) : ?>
            <a class="btn btn-primary" href="<?php echo $this->beginUrl('text'); ?>">
                <?php echo Text::_('COM_BOOTCRAFT_ARTICLE_FROM_TEXT'); ?>
            </a>
        <?php endif; ?>
        <?php if ($this->beginnings['layout'] !== null && !$this->isDamaged) : ?>
            <a class="btn btn-<?php echo $hasText ? 'secondary' : 'primary'; ?>"
                href="<?php echo $this->beginUrl('layout'); ?>">
                <?php echo Text::_('COM_BOOTCRAFT_ARTICLE_FROM_LAYOUT'); ?>
            </a>
        <?php endif; ?>
        <a class="btn btn-secondary" href="<?php echo $this->beginUrl('empty'); ?>">
            <?php echo Text::_('COM_BOOTCRAFT_DAMAGED_EMPTY'); ?>
        </a>
        <a class="btn btn-secondary" href="<?php echo $form; ?>">
            <?php echo Text::_('COM_BOOTCRAFT_ARTICLE_BACK'); ?>
        </a>
    </main>
<?php endif; ?>
