<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Module\Layout\Site\Dispatcher;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Module\Layouts;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Site\Service\BootstrapCss;

defined('_JEXEC') or die;

/**
 * Shows the layout of a module. Without one, Joomla gets nothing and leaves out the whole module with its title.
 *
 * It is never kept in Joomla's cache for modules, so changes of global colours and of elements appear at once.
 */
class Dispatcher extends AbstractModuleDispatcher
{
    /**
     * @return  array<string, mixed>|false
     */
    protected function getLayoutData(): array|false
    {
        $html = $this->render();

        return $html === '' ? false : ['html' => $html] + parent::getLayoutData();
    }

    private function render(): string
    {
        $document = $this->app->getDocument();

        if (!$document instanceof HtmlDocument || !ComponentHelper::isEnabled('com_bootcraft')) {
            return '';
        }

        /** @var BootcraftComponent $component */
        $component = $this->app->bootComponent('com_bootcraft');
        $id        = (int) $this->module->id;
        $content   = (new Layouts(Factory::getContainer()->get(DatabaseInterface::class)))->row($id)?->content;

        if ($content === null) {
            return '';
        }

        try {
            $page = $component->getPageReader()->readStored($content);
        } catch (InvalidPage $e) {
            // The details are for the administrator, not for visitors.
            Log::add("The module $id cannot be shown: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');

            return '';
        }

        // The page itself and copies of this module can have elements with the same ids.
        $html = $component->show($page->withIdPrefix("m$id-"), $document);

        if ($html !== '') {
            // Rows reach a little over the container around them, in some templates further than its padding. In
            // positions that touch the edge of the screen, the whole page could then be moved sideways on phones.
            $document->getWebAssetManager()
                ->addInlineStyle('.mod-bootcraft{overflow-x:clip}', ['name' => 'mod_bootcraft']);
            BootstrapCss::apply(
                $document,
                (string) ComponentHelper::getParams('com_bootcraft')->get('load_bootstrap', 'auto'),
                $this->app->getDispatcher()
            );
        }

        return $html;
    }
}
