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
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Renderer\LinkResolver;
use Sitefactory\SFPageBuilder\Renderer\PageRenderer;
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
            }
        );
    }
}
