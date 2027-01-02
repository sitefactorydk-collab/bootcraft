<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

/** @var string $html The layout. Everything in it is escaped already. */
/** @var string $tag  "header" or "footer" in the positions for them, otherwise "div". */
/** @var object $module */

$isPart = (int) $module->id === 0;

if ($isPart) {
    // A header or footer is no module of Joomla. Joomla puts its button "Edit" into a tag at the very beginning.
    echo "<!-- -->\n";
}
?>
<<?php echo $tag; ?> class="com-bootcraft-page mod-bootcraft<?php echo $isPart ? ' bootcraft-part' : ''; ?>">
<?php echo $html, "\n"; ?>
</<?php echo $tag; ?>>
