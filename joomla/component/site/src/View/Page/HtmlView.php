<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Site\View\Page;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Registry\Registry;
use RuntimeException;
use Sitefactory\SFPageBuilder\Administrator\Extension\SFPageBuilderComponent;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Site\Service\BootstrapCss;
use Sitefactory\SFPageBuilder\Site\Service\SiteLinks;

defined('_JEXEC') or die;

/**
 * A page as visitors see it.
 */
class HtmlView extends BaseHtmlView
{
    protected object $item;

    /** The options of the menu item, if there is one. */
    protected Registry $params;

    /** The rendered page. Everything in it is escaped already. */
    protected string $html = '';

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        /** @var SiteApplication $app */
        $app = Factory::getApplication();

        $this->item   = $this->getModel()->getItem();
        $this->params = $app->getParams();

        if (!in_array((int) $this->item->access, $this->getCurrentUser()->getAuthorisedViewLevels(), true)) {
            throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->html = $this->render();

        $this->prepareDocument($app);
        BootstrapCss::apply(
            $this->getDocument(),
            (string) ComponentHelper::getParams('com_sfpagebuilder')->get('load_bootstrap', 'auto'),
            $app->getDispatcher()
        );

        parent::display($tpl);
    }

    private function render(): string
    {
        /** @var SFPageBuilderComponent $component */
        $component = Factory::getApplication()->bootComponent('com_sfpagebuilder');

        try {
            $page = $component->getPageReader()->readStored($this->item->content);
        } catch (InvalidPage $e) {
            // The details are for the administrator, not for visitors.
            Log::add("Page {$this->item->id} cannot be shown: {$e->getMessage()}", Log::ERROR, 'com_sfpagebuilder');

            throw new RuntimeException(Text::_('COM_SFPAGEBUILDER_ERROR_PAGE_DAMAGED'), 500);
        }

        $component->getAddOns()->useFiles($this->getDocument()->getWebAssetManager(), $page->types());

        $html = $component->getRenderer(new SiteLinks())->render($page);
        $css  = $component->getCss($page, $html);

        if ($css !== '') {
            $this->getDocument()->getWebAssetManager()->addInlineStyle($css, ['name' => 'com_sfpagebuilder.page']);
        }

        return $html;
    }

    private function prepareDocument(SiteApplication $app): void
    {
        $menu     = $app->getMenu()->getActive();
        $document = $this->getDocument();
        $isOwn    = $menu !== null
            && $menu->component === 'com_sfpagebuilder'
            && (int) ($menu->query['id'] ?? 0) === (int) $this->item->id;

        // Without its own menu item, the page must not take over the title and settings of another one.
        $options = $isOwn ? $menu->getParams() : new Registry();

        if (!$isOwn) {
            $app->getPathway()->addItem($this->item->title);
            $this->params->set('show_page_heading', 0);
        }

        $this->params->def('page_heading', $options->get('page_title') ?: $this->item->title);
        $this->setDocumentTitle($options->get('page_title') ?: $this->item->title);

        if ($description = $this->item->metadesc ?: $options->get('menu-meta_description')) {
            $document->setDescription($description);
        }

        if ($robots = $this->item->robots ?: $options->get('robots')) {
            $document->setMetaData('robots', $robots);
        }
    }
}
