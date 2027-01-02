<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

/** @var string $html The layout. Everything in it is escaped already. */
/** @var string $tag  "header" or "footer" in the positions for them, otherwise "div". */
/** @var string $sticky When a header stays at the top: "always" or "large". Empty if it does not. */
/** @var bool   $isPlace Whether the editor asks for an empty place, see Surroundings. */
/** @var object $module */

$isPart = (int) $module->id === 0;

if ($isPart) {
    // A header or footer is no module of Joomla. Joomla puts its button "Edit" into a tag at the very beginning.
    echo "<!-- -->\n";
}

$class = 'com-bootcraft-page mod-bootcraft' . ($isPart ? ' bootcraft-part' : '')
    . ($sticky === '' ? '' : " bootcraft-sticky\" data-bootcraft-sticky=\"$sticky")
    . ($isPlace ? '" data-bootcraft-place="' : '');
?>
<<?php echo $tag; ?> class="<?php echo $class; ?>">
<?php echo $sticky === '' ? '' : "<div class=\"bootcraft-sticky-content\">\n"; ?>
<?php echo $html, "\n"; ?>
<?php echo $sticky === '' ? '' : "</div>\n"; ?>
</<?php echo $tag; ?>>
