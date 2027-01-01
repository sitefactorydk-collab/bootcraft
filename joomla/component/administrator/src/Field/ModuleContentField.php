<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Field;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Sitefactory\Bootcraft\Administrator\Article\OpenButton;

defined('_JEXEC') or die;

/**
 * The button in the form of a module that opens its content in the editor. It sends nothing.
 *
 * Not "ModuleLayout": Joomla has a field "Modulelayout", and PHP does not tell them apart.
 */
class ModuleContentField extends FormField
{
    /**
     * @var string
     */
    protected $type = 'ModuleContent';

    /**
     * There is nothing to fill in, and the text says what it is about.
     */
    protected function getLabel(): string
    {
        return '';
    }

    protected function getInput(): string
    {
        // The form belongs to another component.
        $language = Factory::getApplication()->getLanguage();
        $language->load('com_bootcraft', JPATH_ADMINISTRATOR . '/components/com_bootcraft');
        $language->load('com_bootcraft', JPATH_ADMINISTRATOR);

        $id      = (int) $this->form->getValue('id');
        $problem = match (true) {
            !ComponentHelper::isEnabled('com_bootcraft')              => 'COM_BOOTCRAFT_MODULE_IS_OFF',
            !Factory::getApplication()->isClient('administrator')     => 'COM_BOOTCRAFT_MODULE_ONLY_ADMINISTRATION',
            !OpenButton::isAllowed()                                  => 'COM_BOOTCRAFT_MODULE_NOT_ALLOWED',
            // The plugin tells which module the form has just saved.
            $id === 0 && !PluginHelper::isEnabled('system', 'bootcraft') => 'COM_BOOTCRAFT_MODULE_SAVE_FIRST',
            default                                                   => null,
        };

        if ($problem !== null) {
            return '<div class="alert alert-info">' . Text::_($problem) . '</div>';
        }

        return '<p>' . Text::_('COM_BOOTCRAFT_MODULE_OPEN_DESC') . '</p><p>'
            . OpenButton::html($id, 'btn btn-primary', 'module') . '</p>';
    }
}
