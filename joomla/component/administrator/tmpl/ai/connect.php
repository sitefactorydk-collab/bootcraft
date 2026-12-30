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
use Sitefactory\SFPageBuilder\Administrator\Model\PageModel;
use Sitefactory\SFPageBuilder\Mcp\Access;

/** @var \Sitefactory\SFPageBuilder\Administrator\View\Ai\HtmlView $this */

$levels = [
    Access::READ    => ['COM_SFPAGEBUILDER_AI_ACCESS_READ', 'COM_SFPAGEBUILDER_AI_ACCESS_READ_DESC'],
    Access::DRAFT   => ['COM_SFPAGEBUILDER_AI_ACCESS_DRAFT', 'COM_SFPAGEBUILDER_AI_ACCESS_DRAFT_DESC'],
    Access::PUBLISH => ['COM_SFPAGEBUILDER_AI_ACCESS_PUBLISH', 'COM_SFPAGEBUILDER_AI_ACCESS_PUBLISH_DESC'],
];

// Name of the field => the permission that the user needs, and the texts.
$additions = [
    'elements' => [
        ElementRepository::CREATE,
        'COM_SFPAGEBUILDER_AI_ACCESS_ELEMENTS',
        'COM_SFPAGEBUILDER_AI_ACCESS_ELEMENTS_DESC',
    ],
    'html'     => [
        PageModel::HTML,
        'COM_SFPAGEBUILDER_AI_ACCESS_HTML',
        'COM_SFPAGEBUILDER_AI_ACCESS_HTML_DESC',
    ],
];
?>
<div class="row">
    <div class="col-lg-7">
        <?php if (!$this->isOn) : ?>
            <div class="alert alert-info"><?php echo Text::_('COM_SFPAGEBUILDER_AI_IS_OFF'); ?></div>
        <?php elseif (!$this->isSecure) : ?>
            <div class="alert alert-warning"><?php echo Text::_('COM_SFPAGEBUILDER_AI_NOT_SECURE'); ?></div>
        <?php elseif ($this->request === null) : ?>
            <div class="alert alert-danger">
                <p><?php echo Text::_('COM_SFPAGEBUILDER_AI_BAD_REQUEST'); ?></p>
                <p class="mb-0" lang="en"><?php echo $this->escape($this->mistake); ?></p>
            </div>
        <?php else :
            $name = $this->request->client->name !== ''
                ? $this->request->client->name
                : Text::_('COM_SFPAGEBUILDER_AI_UNNAMED');
            ?>
            <h2><?php echo $this->escape(Text::sprintf('COM_SFPAGEBUILDER_AI_QUESTION', $name)); ?></h2>
            <p>
                <?php echo $this->escape(Text::sprintf(
                    'COM_SFPAGEBUILDER_AI_ACTS_AS',
                    $this->getCurrentUser()->name
                )); ?>
            </p>
            <div class="alert alert-warning">
                <p>
                    <?php echo $this->escape(Text::_('COM_SFPAGEBUILDER_AI_SENT_TO')); ?>
                    <strong class="text-break"><?php echo $this->escape($this->request->host()); ?></strong>
                </p>
                <p class="mb-0">
                    <?php echo Text::_($this->request->isLocal()
                        ? 'COM_SFPAGEBUILDER_AI_WARNING_LOCAL'
                        : 'COM_SFPAGEBUILDER_AI_WARNING'); ?>
                </p>
            </div>
            <form
                action="<?php echo Route::_('index.php?option=com_sfpagebuilder&view=ai'); ?>"
                method="post"
            >
                <fieldset class="mb-4">
                    <legend class="fs-5"><?php echo Text::_('COM_SFPAGEBUILDER_AI_MAY_QUESTION'); ?></legend>
                    <?php foreach ($levels as $level => [$label, $help]) :
                        $id = 'access-' . str_replace(':', '-', $level);
                        ?>
                        <div class="form-check mb-2">
                            <input
                                class="form-check-input"
                                type="radio"
                                name="access"
                                id="<?php echo $id; ?>"
                                value="<?php echo $level; ?>"
                                aria-describedby="<?php echo $id; ?>-help"
                                <?php echo $level === Access::DRAFT ? 'checked' : ''; ?>
                            >
                            <label class="form-check-label" for="<?php echo $id; ?>">
                                <?php echo Text::_($label); ?>
                            </label>
                            <div class="form-text" id="<?php echo $id; ?>-help">
                                <?php echo Text::_($help); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </fieldset>
                <?php foreach ($additions as $name => [$permission, $label, $help]) : ?>
                    <?php if ($this->getCurrentUser()->authorise($permission, 'com_sfpagebuilder')) : ?>
                        <div class="form-check mb-4">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                name="<?php echo $name; ?>"
                                id="access-<?php echo $name; ?>"
                                value="1"
                                aria-describedby="access-<?php echo $name; ?>-help"
                            >
                            <label class="form-check-label" for="access-<?php echo $name; ?>">
                                <?php echo Text::_($label); ?>
                            </label>
                            <div class="form-text" id="access-<?php echo $name; ?>-help">
                                <?php echo Text::_($help); ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
                <input type="hidden" name="request" value="<?php echo $this->escape($this->rawRequest); ?>">
                <?php echo HTMLHelper::_('form.token'); ?>
                <button class="btn btn-primary" type="submit" name="task" value="ai.allow">
                    <?php echo Text::_('COM_SFPAGEBUILDER_AI_ALLOW'); ?>
                </button>
                <button class="btn btn-secondary" type="submit" name="task" value="ai.deny">
                    <?php echo Text::_('COM_SFPAGEBUILDER_AI_DENY'); ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>
