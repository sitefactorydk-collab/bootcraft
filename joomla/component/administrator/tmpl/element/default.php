<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Sitefactory\SFPageBuilder\Administrator\Element\ElementRepository;
use Sitefactory\SFPageBuilder\Mcp\ElementRecord;

/** @var \Sitefactory\SFPageBuilder\Administrator\View\Element\HtmlView $this */

$record     = $this->record;
$definition = $record->newest()->definition;
$state      = match ($record->status()) {
    ElementRecord::DRAFT   => 'COM_SFPAGEBUILDER_ELEMENT_IS_DRAFT',
    ElementRecord::CHANGED => 'COM_SFPAGEBUILDER_ELEMENT_IS_CHANGED',
    default                => 'COM_SFPAGEBUILDER_ELEMENT_IS_APPROVED',
};
// Long lines wrap, so that nobody can hide something to the right of the screen.
$box        = 'max-height: 40rem; overflow: auto; white-space: pre-wrap; overflow-wrap: anywhere;';
?>
<div class="alert <?php echo $record->draft === null ? 'alert-success' : 'alert-warning'; ?>">
    <?php echo Text::_($state); ?>
</div>
<?php if ($this->hasNewScript) : ?>
    <div class="alert alert-danger">
        <?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_HAS_SCRIPT'); ?>
        <?php if (!$this->canApprove) : ?>
            <?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_SCRIPT_NOT_ALLOWED'); ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<p><?php echo $this->escape($definition->description); ?></p>
<p class="small">
    <?php echo $this->escape(Text::sprintf(
        'COM_SFPAGEBUILDER_ELEMENT_FACTS',
        $record->type,
        $definition->version,
        $record->pages
    )); ?>
</p>

<form action="<?php echo Route::_('index.php?option=com_sfpagebuilder&view=elements'); ?>" method="post" class="mb-4">
    <input type="hidden" name="name" value="<?php echo $this->escape(ElementRepository::name($record->type)); ?>">
    <?php // What this screen shows. If it has changed in the meantime, nothing is approved. ?>
    <input type="hidden" name="revision" value="<?php echo $record->revision(); ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
    <?php if ($this->canApprove) : ?>
        <button class="btn btn-success" type="submit" name="task" value="element.approve">
            <?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_APPROVE'); ?>
        </button>
    <?php endif; ?>
    <?php if ($this->canDiscard) : ?>
        <button class="btn btn-secondary" type="submit" name="task" value="element.discard">
            <?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_DISCARD'); ?>
        </button>
    <?php endif; ?>
    <button class="btn btn-secondary" type="submit" name="task" value="element.export">
        <?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_EXPORT'); ?>
    </button>
    <?php if ($this->canDelete && $record->approved !== null) : ?>
        <details class="mt-3">
            <summary><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_DELETE'); ?></summary>
            <p class="mt-2"><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_DELETE_DESC'); ?></p>
            <button class="btn btn-danger" type="submit" name="task" value="element.delete">
                <?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_DELETE_NOW'); ?>
            </button>
        </details>
    <?php endif; ?>
</form>

<h2><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_PREVIEW'); ?></h2>
<p><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_PREVIEW_DESC'); ?></p>
<div
    id="sfpb-element-preview"
    class="border mb-4"
    data-title="<?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_PREVIEW'); ?>"
></div>

<?php foreach ($this->parts as $title => [$newest, $approved]) :
    if ($newest === '' && (string) $approved === '') {
        continue;
    }

    $isNew = $approved !== null && $approved !== $newest;
    ?>
    <h2>
        <?php echo Text::_($title); ?>
        <?php if ($isNew) : ?>
            <span class="badge bg-warning text-dark">
                <?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_PART_CHANGED'); ?>
            </span>
        <?php endif; ?>
    </h2>
    <pre class="border p-3" style="<?php echo $box; ?>" tabindex="0"><code><?php
        echo $this->escape($newest);
    ?></code></pre>
    <?php if ($isNew) : ?>
        <details class="mb-4">
            <summary><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_PART_BEFORE'); ?></summary>
            <pre class="border p-3" style="<?php echo $box; ?>" tabindex="0"><code><?php
                echo $this->escape($approved);
            ?></code></pre>
        </details>
    <?php endif; ?>
<?php endforeach; ?>
