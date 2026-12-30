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
use Sitefactory\SFPageBuilder\Mcp\Access;

/** @var \Sitefactory\SFPageBuilder\Administrator\View\Ai\HtmlView $this */

$action = Route::_('index.php?option=com_sfpagebuilder&view=ai');
$levels = [
    Access::READ    => 'COM_SFPAGEBUILDER_AI_ACCESS_READ',
    Access::DRAFT   => 'COM_SFPAGEBUILDER_AI_ACCESS_DRAFT',
    Access::PUBLISH => 'COM_SFPAGEBUILDER_AI_ACCESS_PUBLISH',
];
$date   = static fn (int $time): string => HTMLHelper::_('date', '@' . $time, Text::_('DATE_FORMAT_LC2'));
?>
<div class="row">
    <div class="col-lg-8">
        <p><?php echo Text::_('COM_SFPAGEBUILDER_AI_INTRO'); ?></p>
        <?php if (!$this->isOn) : ?>
            <div class="alert alert-info"><?php echo Text::_('COM_SFPAGEBUILDER_AI_IS_OFF'); ?></div>
        <?php elseif (!$this->isSecure) : ?>
            <div class="alert alert-warning"><?php echo Text::_('COM_SFPAGEBUILDER_AI_NOT_SECURE'); ?></div>
        <?php else : ?>
            <h2><?php echo Text::_('COM_SFPAGEBUILDER_AI_HOW_TITLE'); ?></h2>
            <ol>
                <li><?php echo Text::_('COM_SFPAGEBUILDER_AI_HOW_ADD'); ?></li>
                <li><?php echo Text::_('COM_SFPAGEBUILDER_AI_HOW_ADDRESS'); ?></li>
                <li><?php echo Text::_('COM_SFPAGEBUILDER_AI_HOW_ALLOW'); ?></li>
            </ol>
            <label class="form-label" for="ai-address">
                <?php echo Text::_('COM_SFPAGEBUILDER_AI_ADDRESS'); ?>
            </label>
            <input
                class="form-control font-monospace"
                id="ai-address"
                type="text"
                readonly
                value="<?php echo $this->escape($this->address); ?>"
            >
        <?php endif; ?>
    </div>
</div>

<h2 class="mt-5"><?php echo Text::_('COM_SFPAGEBUILDER_AI_CONNECTIONS'); ?></h2>
<?php if ($this->connections === []) : ?>
    <p><?php echo Text::_('COM_SFPAGEBUILDER_AI_NO_CONNECTIONS'); ?></p>
<?php else : ?>
    <table class="table">
        <caption class="visually-hidden"><?php echo Text::_('COM_SFPAGEBUILDER_AI_CONNECTIONS'); ?></caption>
        <thead>
            <tr>
                <th scope="col"><?php echo Text::_('COM_SFPAGEBUILDER_AI_APP'); ?></th>
                <?php if ($this->seesAll) : ?>
                    <th scope="col"><?php echo Text::_('COM_SFPAGEBUILDER_AI_USER'); ?></th>
                <?php endif; ?>
                <th scope="col"><?php echo Text::_('COM_SFPAGEBUILDER_AI_MAY'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SFPAGEBUILDER_AI_SINCE'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SFPAGEBUILDER_AI_LAST_USED'); ?></th>
                <td></td>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($this->connections as $connection) :
                $name     = $connection->name !== '' ? $connection->name : Text::_('COM_SFPAGEBUILDER_AI_UNNAMED');
                $withdraw = Text::sprintf('COM_SFPAGEBUILDER_AI_WITHDRAW_FROM', $name);
                ?>
                <tr>
                    <th scope="row">
                        <?php echo $this->escape($name); ?>
                        <div class="small fw-normal"><?php echo $this->escape($connection->host); ?></div>
                    </th>
                    <?php if ($this->seesAll) : ?>
                        <td><?php echo $this->escape($connection->user ?? ''); ?></td>
                    <?php endif; ?>
                    <td>
                        <?php echo Text::_($levels[Access::level($connection->access)] ?? ''); ?>
                        <?php if (Access::allows($connection->access, Access::ELEMENTS)) : ?>
                            <div><?php echo Text::_('COM_SFPAGEBUILDER_AI_ACCESS_ELEMENTS'); ?></div>
                        <?php endif; ?>
                        <?php if (Access::allows($connection->access, Access::HTML)) : ?>
                            <div><?php echo Text::_('COM_SFPAGEBUILDER_AI_ACCESS_HTML'); ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $date((int) $connection->created); ?></td>
                    <td>
                        <?php echo $connection->last_used
                            ? $date((int) $connection->last_used)
                            : Text::_('JNEVER'); ?>
                    </td>
                    <td>
                        <form action="<?php echo $action; ?>" method="post">
                            <input type="hidden" name="task" value="ai.withdraw">
                            <input type="hidden" name="id" value="<?php echo (int) $connection->id; ?>">
                            <?php echo HTMLHelper::_('form.token'); ?>
                            <button
                                class="btn btn-danger btn-sm"
                                type="submit"
                                aria-label="<?php echo $this->escape($withdraw); ?>"
                            ><?php echo Text::_('COM_SFPAGEBUILDER_AI_WITHDRAW'); ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
