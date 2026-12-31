<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Extension;

use Joomla\CMS\Component\Router\RouterServiceInterface;
use Joomla\CMS\Component\Router\RouterServiceTrait;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Sitefactory\SFPageBuilder\Administrator\AddOn\AddOns;
use Sitefactory\SFPageBuilder\Administrator\Model\DesignModel;
use Sitefactory\SFPageBuilder\Elements\Design;
use Sitefactory\SFPageBuilder\Elements\Node;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Renderer\LinkResolver;
use Sitefactory\SFPageBuilder\Renderer\PageRenderer;
use Sitefactory\SFPageBuilder\Renderer\PlainLinks;
use Sitefactory\SFPageBuilder\Site\Service\SiteLinks;
use Sitefactory\SFPageBuilder\Site\Service\SiteMedia;
use Throwable;

defined('_JEXEC') or die;

/**
 * The component. It gives every part of Joomla the same set of elements.
 */
class SFPageBuilderComponent extends MVCComponent implements RouterServiceInterface
{
    use RouterServiceTrait;

    private ?AddOns $addOns = null;

    public function getAddOns(): AddOns
    {
        return $this->addOns ??= new AddOns(
            Factory::getApplication(),
            Factory::getContainer()->get(DatabaseInterface::class)
        );
    }

    public function getElements(): Registry
    {
        return $this->getAddOns()->getRegistry();
    }

    public function getDesign(): Design
    {
        return DesignModel::read(Factory::getContainer()->get(DatabaseInterface::class));
    }

    /**
     * Everything that a page needs in a style tag: the styles of its elements, and the global colours and fonts if it
     * uses any. It is empty if the page needs nothing.
     */
    public function getCss(Page $page, string $html): string
    {
        $css = $this->getRenderer(new PlainLinks())->css($page);

        return (str_contains($css . $html, 'var(--sfpb-') ? $this->getDesign()->css() : '') . $css;
    }

    /**
     * A stored page for the editor: what it can put on the page, and what visitors would get.
     *
     * @return array{page: mixed, unavailable: string[], html: string, css: string}
     */
    public function describe(Page $page): array
    {
        $html = $this->getRenderer(new SiteLinks())->render($page);

        return [
            'page'        => json_decode($page->toJson()),
            'unavailable' => array_map(static fn (Node $node): string => $node->id, $page->unavailable()),
            'html'        => $html,
            'css'         => $this->getCss($page, $html),
        ];
    }

    public function getPageReader(): PageReader
    {
        return new PageReader($this->getElements());
    }

    /**
     * @param null|callable(string, Throwable): void $onError Gets the type of an element and what the PHP of its
     *                                                        add-on has thrown. By default, it goes to Joomla's log.
     */
    public function getRenderer(LinkResolver $links, ?callable $onError = null): PageRenderer
    {
        return new PageRenderer(
            $this->getElements(),
            $links,
            $this->getAddOns(),
            $onError ?? static function (string $type, Throwable $e): void {
                $text = "The PHP code of the element $type failed: {$e->getMessage()}"
                    . " in {$e->getFile()}, line {$e->getLine()}";
                Log::add($text, Log::ERROR, 'com_sfpagebuilder');
            },
            new SiteMedia()
        );
    }
}
