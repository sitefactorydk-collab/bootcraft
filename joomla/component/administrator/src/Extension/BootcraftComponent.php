<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Extension;

use Joomla\CMS\Association\AssociationServiceInterface;
use Joomla\CMS\Association\AssociationServiceTrait;
use Joomla\CMS\Component\Router\RouterServiceInterface;
use Joomla\CMS\Component\Router\RouterServiceTrait;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Psr\Container\ContainerInterface;
use Sitefactory\Bootcraft\Administrator\AddOn\AddOns;
use Sitefactory\Bootcraft\Administrator\Model\DesignModel;
use Sitefactory\Bootcraft\Elements\Design;
use Sitefactory\Bootcraft\Elements\Node;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Renderer\FieldValues;
use Sitefactory\Bootcraft\Renderer\LinkResolver;
use Sitefactory\Bootcraft\Renderer\MediaResolver;
use Sitefactory\Bootcraft\Renderer\Navigation;
use Sitefactory\Bootcraft\Renderer\NoFields;
use Sitefactory\Bootcraft\Renderer\NoNavigation;
use Sitefactory\Bootcraft\Renderer\NoVisitorTools;
use Sitefactory\Bootcraft\Renderer\PageRenderer;
use Sitefactory\Bootcraft\Renderer\PlainLinks;
use Sitefactory\Bootcraft\Renderer\PlainMedia;
use Sitefactory\Bootcraft\Renderer\ReadableCopy;
use Sitefactory\Bootcraft\Renderer\VisitorTools;
use Sitefactory\Bootcraft\Site\Service\SiteLinks;
use Sitefactory\Bootcraft\Site\Service\SiteMedia;
use Sitefactory\Bootcraft\Site\Service\SiteNavigation;
use Sitefactory\Bootcraft\Site\Service\SiteVisitorTools;
use Throwable;

defined('_JEXEC') or die;

/**
 * The component. It gives every part of Joomla the same set of elements.
 */
class BootcraftComponent extends MVCComponent implements
    AssociationServiceInterface,
    BootableExtensionInterface,
    RouterServiceInterface
{
    use AssociationServiceTrait;
    use RouterServiceTrait;

    private ?AddOns $addOns = null;

    /**
     * Joomla writes what goes wrong nowhere unless somebody asks for it.
     */
    public function boot(ContainerInterface $container): void
    {
        Log::addLogger(['text_file' => 'com_bootcraft.php'], Log::ERROR | Log::WARNING, ['com_bootcraft']);
    }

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

        return (str_contains($css . $html, 'var(--bootcraft-') ? $this->getDesign()->css() : '') . $css;
    }

    /**
     * A stored page for the editor: what it can put on the page, and what visitors would get.
     *
     * @return array{page: mixed, unavailable: string[], html: string, css: string}
     */
    public function describe(Page $page, FieldValues $fields = new NoFields()): array
    {
        $html = $this->siteRenderer($fields)->render($page);

        return [
            'page'        => json_decode($page->toJson()),
            'unavailable' => array_map(static fn (Node $node): string => $node->id, $page->unavailable()),
            'html'        => $html,
            'css'         => $this->getCss($page, $html),
        ];
    }

    /**
     * The texts, images and links of a page as simple HTML, with the addresses as they are stored.
     *
     * @return array{intro: string, rest: string}
     */
    public function getReadableCopy(Page $page): array
    {
        return ReadableCopy::of($this->getRenderer(new PlainLinks(), null, new PlainMedia())->render($page));
    }

    /**
     * Renders a page for visitors, and loads what it needs: the CSS and JavaScript of its elements, and its styles.
     * Bootstrap's CSS is not part of it.
     *
     * If there are several on one page of the website, each needs a prefix for its ids. See Page::withIdPrefix().
     */
    public function show(Page $page, HtmlDocument $document, FieldValues $fields = new NoFields()): string
    {
        $assets = $document->getWebAssetManager();
        $this->getAddOns()->useFiles($assets, $page->types());

        $html = $this->siteRenderer($fields)->render($page);
        $css  = $this->getCss($page, $html);

        if ($css !== '') {
            // A second one with the same name would replace the first.
            $assets->addInlineStyle($css, ['name' => "com_bootcraft.{$page->idPrefix}page"]);
        }

        return $html;
    }

    /**
     * With everything that the website itself has: its links, menus, search, login and languages.
     */
    private function siteRenderer(FieldValues $fields): PageRenderer
    {
        $app = Factory::getApplication();

        return $this->getRenderer(
            new SiteLinks(),
            fields: $fields,
            navigation: new SiteNavigation($app),
            tools: new SiteVisitorTools($app)
        );
    }

    public function getPageReader(): PageReader
    {
        return new PageReader($this->getElements());
    }

    /**
     * @param null|callable(string, Throwable): void $onError Gets the type of an element and what the PHP of its
     *                                                        add-on has thrown. By default, it goes to Joomla's log.
     * @param MediaResolver $media Turns stored addresses of files into those for visitors.
     */
    public function getRenderer(
        LinkResolver $links,
        ?callable $onError = null,
        MediaResolver $media = new SiteMedia(),
        FieldValues $fields = new NoFields(),
        Navigation $navigation = new NoNavigation(),
        VisitorTools $tools = new NoVisitorTools()
    ): PageRenderer {
        return new PageRenderer(
            $this->getElements(),
            $links,
            $this->getAddOns(),
            $onError ?? static function (string $type, Throwable $e): void {
                $text = "The PHP code of the element $type failed: {$e->getMessage()}"
                    . " in {$e->getFile()}, line {$e->getLine()}";
                Log::add($text, Log::ERROR, 'com_bootcraft');
            },
            $media,
            $fields,
            $navigation,
            $tools
        );
    }
}
