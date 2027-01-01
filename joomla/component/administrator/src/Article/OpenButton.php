<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Article;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

/**
 * The button in Joomla's form for articles that saves the article and opens it in the editor.
 */
final class OpenButton
{
    /**
     * Whoever may use the component may also use it in the articles that they may edit.
     */
    public static function isAllowed(): bool
    {
        return (bool) Factory::getApplication()->getIdentity()?->authorise('core.manage', 'com_bootcraft');
    }

    /**
     * @param   int  $id  The article, or 0 for a new one.
     */
    public static function html(int $id, string $class): string
    {
        Factory::getApplication()->getDocument()->getWebAssetManager()->getRegistry()
            ->addExtensionRegistryFile('com_bootcraft');
        Factory::getApplication()->getDocument()->getWebAssetManager()->useScript('com_bootcraft.article');

        // Joomla's form goes to this address after it has saved the article.
        $next = base64_encode('index.php?option=com_bootcraft&task=article.edit' . ($id > 0 ? "&id=$id" : ''));

        return '<button type="button" class="' . $class . '" data-bootcraft-article="open" data-next="' . $next . '">'
            . '<span class="icon-pencil-alt" aria-hidden="true"></span> '
            . Text::_('COM_BOOTCRAFT_ARTICLE_OPEN') . '</button>';
    }
}
