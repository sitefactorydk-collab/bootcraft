<?php

/**
 * A template without any style, which only shows the page with our positions for headers and footers.
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;
?>
<!DOCTYPE html>
<html lang="<?php echo $this->language; ?>">
<head>
    <jdoc:include type="metas" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <jdoc:include type="styles" />
    <jdoc:include type="scripts" />
</head>
<body>
    <jdoc:include type="modules" name="bootcraft-header" style="none" />
    <main><jdoc:include type="component" /></main>
    <jdoc:include type="modules" name="bootcraft-footer" style="none" />
</body>
</html>
