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
use Sitefactory\Bootcraft\Administrator\Part\Parts;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Site\Service\BootstrapCss;

defined('_JEXEC') or die;

/**
 * Shows the layout of a module. Without one, Joomla gets nothing and leaves out the whole module with its title.
 *
 * Headers and footers come this way, too: the system plugin adds them to Joomla's list of modules.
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
        $part = Parts::inModule($this->module);

        if ($part->isPlace ?? false) {
            $this->preparePlace();

            return ['html' => '', 'tag' => $this->tag(), 'sticky' => '', 'isPlace' => true] + parent::getLayoutData();
        }

        $html = $this->render();

        return $html === '' ? false : [
            'html'    => $html,
            'tag'     => $this->tag(),
            'sticky'  => $this->sticky(),
            'isPlace' => false,
        ] + parent::getLayoutData();
    }

    /**
     * When a header stays at the top, or an empty text if it does not. This also loads what it needs.
     */
    private function sticky(): string
    {
        $sticky = Parts::inModule($this->module)?->sticky ?? Parts::NOT_STICKY;

        if ($sticky === Parts::NOT_STICKY) {
            return '';
        }

        $assets = $this->app->getDocument()->getWebAssetManager();
        $folder = JPATH_ROOT . '/media/com_bootcraft';
        $name   = 'bootcraft.sticky';
        $assets->registerAndUseStyle($name, 'com_bootcraft/sticky.css', [
            'version' => (string) filemtime("$folder/css/sticky.css"),
        ]);
        $assets->registerAndUseScript($name, 'com_bootcraft/sticky.js', [
            'version' => (string) filemtime("$folder/js/sticky.js"),
        ], ['defer' => true]);

        return $sticky;
    }

    /**
     * In the positions that are made for it, the header is the header of the website for screen readers. In others, the
     * template already has such a tag around the position.
     */
    private function tag(): string
    {
        $kind = Parts::inModule($this->module)?->kind;

        return $kind !== null && $this->module->position === Parts::POSITIONS[$kind] ? $kind : 'div';
    }

    /**
     * The editor puts the header or footer into this place, and somebody can add any element there. The styles come at
     * the same moment as for visitors, so that they have the same order.
     */
    private function preparePlace(): void
    {
        $document = $this->app->getDocument();

        if (!$document instanceof HtmlDocument) {
            return;
        }

        /** @var BootcraftComponent $component */
        $component = $this->app->bootComponent('com_bootcraft');
        $component->getAddOns()->useFiles(
            $document->getWebAssetManager(),
            array_keys($component->getElements()->all()),
            false
        );
        $this->addStyles($document);
    }

    private function addStyles(HtmlDocument $document): void
    {
        // Rows reach a little over the container around them, in some templates further than its padding. In
        // positions that touch the edge of the screen, the whole page could then be moved sideways on phones.
        $document->getWebAssetManager()
            ->addInlineStyle(
                '.mod-bootcraft{overflow-x:clip}.bootcraft-part{width:100%}',
                ['name' => 'mod_bootcraft']
            );
        BootstrapCss::apply(
            $document,
            (string) ComponentHelper::getParams('com_bootcraft')->get('load_bootstrap', 'auto'),
            $this->app->getDispatcher()
        );
    }

    private function render(): string
    {
        $document = $this->app->getDocument();

        if (!$document instanceof HtmlDocument || !ComponentHelper::isEnabled('com_bootcraft')) {
            return '';
        }

        /** @var BootcraftComponent $component */
        $component = $this->app->bootComponent('com_bootcraft');
        $part      = Parts::inModule($this->module);
        $id        = (int) ($part ?? $this->module)->id;
        $content   = $part !== null
            ? $part->content
            : (new Layouts(Factory::getContainer()->get(DatabaseInterface::class)))->row($id)?->content;

        if ($content === null) {
            return '';
        }

        try {
            $page = $component->getPageReader()->readStored($content);
        } catch (InvalidPage $e) {
            // The details are for the administrator, not for visitors.
            $what = $part === null ? 'module' : $part->kind;
            Log::add("The $what $id cannot be shown: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');

            return '';
        }

        // The page itself and copies of this module can have elements with the same ids.
        $prefix = $part === null ? 'm' : 'p';
        $html   = $component->show($page->withIdPrefix("$prefix$id-"), $document);

        if ($html !== '') {
            $this->addStyles($document);
        }

        return $html;
    }
}
