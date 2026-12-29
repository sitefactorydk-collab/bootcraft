<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Site\Service;

use Joomla\CMS\Router\Route;
use Sitefactory\SFPageBuilder\Renderer\LinkResolver;

defined('_JEXEC') or die;

/**
 * Turns Joomla's internal addresses inside a page into readable ones.
 */
final class SiteLinks implements LinkResolver
{
    public function resolve(string $url): string
    {
        return preg_match('/^index\.php(\?|$)/D', $url) ? Route::link('site', $url, false) : $url;
    }
}
