<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Site\Helper;

use Joomla\CMS\Language\Multilanguage;

defined('_JEXEC') or die;

/**
 * Internal addresses of pages. Joomla's router turns them into readable ones.
 */
abstract class RouteHelper
{
    /**
     * @param string $slug     The id, or better "id:alias".
     * @param string $language The language of the page, or "*".
     */
    public static function getPageRoute(string $slug, string $language = '*'): string
    {
        $route = "index.php?option=com_sfpagebuilder&view=page&id=$slug";

        return $language !== '*' && Multilanguage::isEnabled() ? "$route&lang=$language" : $route;
    }
}
