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
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Registry;

defined('_JEXEC') or die;

/**
 * The component. It gives every part of Joomla the same set of elements.
 */
class SFPageBuilderComponent extends MVCComponent implements RouterServiceInterface
{
    use RouterServiceTrait;

    private ?Registry $elements = null;

    public function getElements(): Registry
    {
        return $this->elements ??= Registry::builtIn();
    }

    public function getPageReader(): PageReader
    {
        return new PageReader($this->getElements());
    }
}
