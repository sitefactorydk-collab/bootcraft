<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

/** @var \Sitefactory\SFPageBuilder\Site\View\Page\HtmlView $this */

$class = trim((string) $this->params->get('pageclass_sfx'));
?>
<div class="<?php echo $this->escape(trim("com-sfpagebuilder-page $class")); ?>">
<?php if ($this->params->get('show_page_heading')) : ?>
    <div class="page-header">
        <h1><?php echo $this->escape($this->params->get('page_heading')); ?></h1>
    </div>
<?php endif; ?>
<?php echo $this->html, "\n"; ?>
</div>
