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

/** @var \Sitefactory\SFPageBuilder\Administrator\View\Elements\HtmlView $this */

$action   = Route::_('index.php?option=com_sfpagebuilder&view=elements');
$statuses = [
    ElementRecord::DRAFT    => ['COM_SFPAGEBUILDER_ELEMENT_STATUS_DRAFT', 'bg-warning text-dark'],
    ElementRecord::CHANGED  => ['COM_SFPAGEBUILDER_ELEMENT_STATUS_CHANGED', 'bg-warning text-dark'],
    ElementRecord::APPROVED => ['COM_SFPAGEBUILDER_ELEMENT_STATUS_APPROVED', 'bg-success'],
];
?>
<p><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENTS_INTRO'); ?></p>

<?php foreach ($this->damaged as $type => [$problem, $revision]) :
    $delete = Text::sprintf('COM_SFPAGEBUILDER_ELEMENT_DELETE_NAMED', $type);
    ?>
    <div class="alert alert-danger">
        <p><?php echo $this->escape(Text::sprintf('COM_SFPAGEBUILDER_ELEMENT_PROBLEM', $type, $problem)); ?></p>
        <?php if ($this->canDelete) : ?>
            <form action="<?php echo $action; ?>" method="post">
                <input type="hidden" name="task" value="element.delete">
                <input type="hidden" name="name" value="<?php echo $this->escape(ElementRepository::name($type)); ?>">
                <input type="hidden" name="revision" value="<?php echo $this->escape($revision); ?>">
                <?php echo HTMLHelper::_('form.token'); ?>
                <button class="btn btn-danger btn-sm" type="submit"><?php echo $this->escape($delete); ?></button>
            </form>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<?php if ($this->records === []) : ?>
    <p><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENTS_NONE'); ?></p>
<?php else : ?>
    <table class="table">
        <caption class="visually-hidden"><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENTS'); ?></caption>
        <thead>
            <tr>
                <th scope="col"><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT'); ?></th>
                <th scope="col"><?php echo Text::_('JSTATUS'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_PAGES'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SFPAGEBUILDER_HEADING_MODIFIED'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($this->records as $record) :
                [$status, $class] = $statuses[$record->status()];
                $name             = ElementRepository::name($record->type);
                $definition       = $record->newest()->definition;
                ?>
                <tr>
                    <th scope="row">
                        <a href="<?php echo Route::_("index.php?option=com_sfpagebuilder&view=element&name=$name"); ?>">
                            <?php echo $this->escape($definition->title); ?>
                        </a>
                        <div class="small fw-normal"><?php echo $this->escape($definition->description); ?></div>
                    </th>
                    <td><span class="badge <?php echo $class; ?>"><?php echo Text::_($status); ?></span></td>
                    <td><?php echo $record->pages; ?></td>
                    <td><?php echo HTMLHelper::_('date', $record->modified, Text::_('DATE_FORMAT_LC4')); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php if ($this->canImport) : ?>
    <h2 class="mt-5"><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_IMPORT_TITLE'); ?></h2>
    <p><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_IMPORT_DESC'); ?></p>
    <form action="<?php echo $action; ?>" method="post" enctype="multipart/form-data" class="col-lg-6">
        <label class="form-label" for="element-file"><?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_FILE'); ?></label>
        <input
            class="form-control mb-3"
            type="file"
            id="element-file"
            name="file"
            accept=".json,application/json"
            required
        >
        <input type="hidden" name="task" value="element.import">
        <?php echo HTMLHelper::_('form.token'); ?>
        <button class="btn btn-primary" type="submit">
            <?php echo Text::_('COM_SFPAGEBUILDER_ELEMENT_IMPORT'); ?>
        </button>
    </form>
<?php endif; ?>
