<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \Sitefactory\Bootcraft\Administrator\View\Transfer\HtmlView $this */

$action = Route::_('index.php?option=com_bootcraft&view=transfer');
$list   = Route::_('index.php?option=com_bootcraft&view=pages');

$warnings = [
    'COM_BOOTCRAFT_TRANSFER_NOT_INCLUDED' => $this->export->missing ?? [],
    'COM_BOOTCRAFT_TRANSFER_LINKS_HERE'   => $this->export->links ?? [],
];

if (!$this->isPossible) : ?>
    <div class="alert alert-warning"><?php echo Text::_('COM_BOOTCRAFT_TRANSFER_NOT_POSSIBLE'); ?></div>
    <?php return; ?>
<?php endif; ?>
<section class="col-lg-8 mb-5" aria-labelledby="export-title">
    <h2 id="export-title"><?php echo Text::_('COM_BOOTCRAFT_TRANSFER_EXPORT'); ?></h2>
    <p><?php echo Text::_('COM_BOOTCRAFT_TRANSFER_EXPORT_DESC'); ?></p>

    <?php if ($this->problem !== '') : ?>
        <div class="alert alert-danger"><?php echo $this->escape($this->problem); ?></div>
    <?php endif; ?>

    <form action="<?php echo $action; ?>" method="post">
        <fieldset class="mb-4">
            <legend class="h3"><?php echo Text::_('COM_BOOTCRAFT_PAGES'); ?></legend>
            <?php if ($this->export === null) : ?>
                <p><?php echo Text::_('COM_BOOTCRAFT_TRANSFER_CHOOSE_PAGES'); ?></p>
                <a class="btn btn-secondary" href="<?php echo $list; ?>">
                    <?php echo Text::_('COM_BOOTCRAFT_TRANSFER_TO_PAGES'); ?>
                </a>
            <?php else : ?>
                <?php foreach ($this->export->pages as $i => $page) : ?>
                    <div class="form-check">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            name="pages[]"
                            id="export-page-<?php echo $i; ?>"
                            value="<?php echo $this->pages[$i]; ?>"
                            checked
                        >
                        <label class="form-check-label" for="export-page-<?php echo $i; ?>">
                            <?php echo $this->escape($page->title); ?>
                        </label>
                    </div>
                <?php endforeach; ?>
                <p class="mt-3">
                    <?php echo Text::plural('COM_BOOTCRAFT_TRANSFER_N_FILES', count($this->export->media)); ?>
                    <?php if ($this->export->media !== []) : ?>
                        (<?php echo HTMLHelper::_('number.bytes', $this->export->mediaSize()); ?>)
                    <?php endif; ?>
                </p>
                <?php foreach ($warnings as $text => $addresses) : ?>
                    <?php if ($addresses !== []) : ?>
                        <div class="alert alert-warning">
                            <p><?php echo Text::_($text); ?></p>
                            <ul class="mb-0">
                                <?php foreach ($addresses as $address) : ?>
                                    <li class="text-break"><?php echo $this->escape($address); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </fieldset>

        <fieldset class="mb-4">
            <legend class="h3"><?php echo Text::_('COM_BOOTCRAFT_EDITOR_SAVED_SECTIONS'); ?></legend>
            <?php if ($this->sections === []) : ?>
                <p><?php echo Text::_('COM_BOOTCRAFT_EDITOR_NO_SECTIONS'); ?></p>
            <?php endif; ?>
            <?php foreach ($this->sections as $section) : ?>
                <div class="form-check">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        name="sections[]"
                        id="export-section-<?php echo (int) $section['id']; ?>"
                        value="<?php echo (int) $section['id']; ?>"
                    >
                    <label class="form-check-label" for="export-section-<?php echo (int) $section['id']; ?>">
                        <?php echo $this->escape($section['title']); ?>
                    </label>
                </div>
            <?php endforeach; ?>
        </fieldset>

        <?php if ($this->export !== null || $this->sections !== []) : ?>
            <input type="hidden" name="task" value="transfer.export">
            <?php echo HTMLHelper::_('form.token'); ?>
            <button class="btn btn-primary" type="submit">
                <?php echo Text::_('COM_BOOTCRAFT_TRANSFER_DOWNLOAD'); ?>
            </button>
        <?php endif; ?>
    </form>
</section>

<?php if ($this->mayImport) : ?>
    <section class="col-lg-8" aria-labelledby="import-title">
        <h2 id="import-title"><?php echo Text::_('COM_BOOTCRAFT_TRANSFER_IMPORT'); ?></h2>
        <p><?php echo Text::_('COM_BOOTCRAFT_TRANSFER_IMPORT_DESC'); ?></p>
        <form action="<?php echo $action; ?>" method="post" enctype="multipart/form-data">
            <div class="mb-4">
                <label class="form-label" for="import-file">
                    <?php echo Text::_('COM_BOOTCRAFT_TRANSFER_FILE'); ?>
                </label>
                <input
                    class="form-control"
                    type="file"
                    id="import-file"
                    name="file"
                    accept=".zip,application/zip"
                    aria-describedby="import-file-help"
                    required
                >
                <div class="form-text" id="import-file-help">
                    <?php echo Text::sprintf(
                        'COM_BOOTCRAFT_TRANSFER_FILE_LIMIT',
                        HTMLHelper::_('number.bytes', $this->maxUpload)
                    ); ?>
                </div>
            </div>
            <fieldset class="mb-4">
                <legend class="h3"><?php echo Text::_('COM_BOOTCRAFT_TRANSFER_LOOK'); ?></legend>
                <?php foreach (['original', 'site'] as $look) :
                    $key = 'COM_BOOTCRAFT_TRANSFER_LOOK_' . strtoupper($look);
                    ?>
                    <div class="form-check mb-2">
                        <input
                            class="form-check-input"
                            type="radio"
                            name="look"
                            id="import-look-<?php echo $look; ?>"
                            value="<?php echo $look; ?>"
                            aria-describedby="import-look-<?php echo $look; ?>-help"
                            <?php echo $look === 'original' ? 'checked' : ''; ?>
                        >
                        <label class="form-check-label" for="import-look-<?php echo $look; ?>">
                            <?php echo Text::_($key); ?>
                        </label>
                        <div class="form-text" id="import-look-<?php echo $look; ?>-help">
                            <?php echo Text::_("{$key}_DESC"); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </fieldset>
            <input type="hidden" name="task" value="transfer.import">
            <?php echo HTMLHelper::_('form.token'); ?>
            <button class="btn btn-primary" type="submit">
                <?php echo Text::_('COM_BOOTCRAFT_TRANSFER_IMPORT'); ?>
            </button>
        </form>
    </section>
<?php endif; ?>
