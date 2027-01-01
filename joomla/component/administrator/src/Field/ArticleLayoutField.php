<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Field;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Sitefactory\Bootcraft\Administrator\Article\OpenButton;

defined('_JEXEC') or die;

/**
 * Stands in the form of an article instead of Joomla's text editor while the article has a layout. Otherwise, somebody
 * could change the text without noticing that visitors see the layout. It sends nothing.
 */
class ArticleLayoutField extends FormField
{
    /**
     * @var string
     */
    protected $type = 'ArticleLayout';

    /**
     * There is nothing to fill in, and the text says what it is about.
     */
    protected function getLabel(): string
    {
        return '';
    }

    protected function getInput(): string
    {
        $html = '<p>' . Text::_('COM_BOOTCRAFT_ARTICLE_HAS_LAYOUT') . '</p>';

        if (!Factory::getApplication()->isClient('administrator')) {
            return "<div class=\"alert alert-info\">$html<p class=\"mb-0\">"
                . Text::_('COM_BOOTCRAFT_ARTICLE_ONLY_ADMINISTRATION') . '</p></div>';
        }

        if (!OpenButton::isAllowed()) {
            return "<div class=\"alert alert-info\">$html<p class=\"mb-0\">"
                . Text::_('COM_BOOTCRAFT_ARTICLE_NOT_ALLOWED') . '</p></div>';
        }

        return "<div class=\"alert alert-info\">$html<p>"
            . OpenButton::html((int) $this->form->getValue('id'), 'btn btn-primary') . '</p><p>'
            . Text::_('COM_BOOTCRAFT_ARTICLE_SWITCH_OFF_DESC') . '</p>'
            . '<button type="button" class="btn btn-outline-primary" data-bootcraft-article="switch-off">'
            . Text::_('COM_BOOTCRAFT_ARTICLE_SWITCH_OFF') . '</button></div>';
    }
}
