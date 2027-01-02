<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Helper;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Model\DesignModel;
use Sitefactory\Bootcraft\Administrator\Model\LibraryModel;
use Sitefactory\Bootcraft\Elements\EditorSchema;
use Sitefactory\Bootcraft\Site\Service\SiteNavigation;
use Sitefactory\Bootcraft\Site\Service\SiteVisitorTools;

defined('_JEXEC') or die;

/**
 * Loads the editor and hands it what it needs to know, for a page, an article, a module, a header or a footer.
 */
final class EditorScreen
{
    /**
     * @param   array<string, mixed>  $own       What is different between pages, articles and the others. See Options
     *                                           in joomla/editor/main.ts.
     * @param   string                $language  The language of what is edited, or "*". Menus are shown in it.
     */
    public static function prepare(HtmlDocument $document, array $own, string $language = '*'): void
    {
        $assets = $document->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_bootcraft');
        $assets->useStyle('com_bootcraft.editor')->useScript('com_bootcraft.editor')->useScript('keepalive');

        $app = Factory::getApplication();
        /** @var BootcraftComponent $component */
        $component = $app->bootComponent('com_bootcraft');
        $site      = Uri::root();
        /** @var DesignModel $design */
        $design = $component->getMVCFactory()->createModel('Design', 'Administrator', ['ignore_request' => true]);
        /** @var LibraryModel $library */
        $library = $component->getMVCFactory()->createModel('Library', 'Administrator', ['ignore_request' => true]);
        $component->getAddOns()->loadLanguages();

        $document->addScriptOptions('com_bootcraft.editor', $own + [
            'token'         => Session::getFormToken(),
            'schema'        => (new EditorSchema($component->getElements(), self::translate(...)))->toArray(),
            'design'        => $design->describe() + ['mayChange' => $design->mayChange()],
            'mayUseLibrary' => $library->mayUse(),
            'mayStore'      => $library->mayAdd(),
            'navigation'    => (new SiteNavigation($app, $language))->describe(),
            'tools'         => (new SiteVisitorTools($app, $language))->describe(),
            'formUrl'       => Route::_('index.php?option=com_bootcraft', false),
            'canvasUrl'     => $site . 'index.php?option=com_bootcraft&view=canvas&tmpl=component',
            'bootstrapUrl'  => $site . 'media/vendor/bootstrap/css/bootstrap.min.css',
            'media'         => [
                'root'       => $site,
                // Null if the user may not see the files. Joomla's media manager checks this again.
                'managerUrl' => $app->getIdentity()->authorise('core.manage', 'com_media')
                    ? Route::_('index.php?option=com_media&view=media&tmpl=component', false)
                    : null,
                'filesUrl'   => Route::_('index.php?option=com_media&format=json&task=api.files&url=1', false),
            ],
        ]);

        self::addTexts();
    }

    /**
     * Hands every text of the editor to JavaScript.
     */
    private static function addTexts(): void
    {
        $file = JPATH_ADMINISTRATOR . '/components/com_bootcraft/language/en-GB/com_bootcraft.ini';

        foreach (array_keys(LanguageHelper::parseIniFile($file)) as $key) {
            if (str_starts_with($key, 'COM_BOOTCRAFT_EDITOR_')) {
                Text::script($key);
            }
        }
    }

    /**
     * The texts of our own elements are in the language file. Those of add-ons and custom elements may not be.
     */
    private static function translate(string $path, string $english): string
    {
        $key = ElementText::key($path);

        return Factory::getApplication()->getLanguage()->hasKey($key) ? Text::_($key) : $english;
    }
}
