<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Site\Service;

use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

defined('_JEXEC') or die;

/**
 * Addresses of the public website that also work in the administration.
 *
 * With URL rewriting, Joomla gives an empty text there for the home page. A browser would then stay where it is.
 */
final class SiteAddress
{
    /**
     * @param   string  $route  One that begins with "index.php", or any other address, which stays as it is.
     *
     * @return  string  Not escaped.
     */
    public static function of(string $route, int $tls = Route::TLS_IGNORE): string
    {
        $address = (string) Route::link('site', $route, false, $tls);

        return str_starts_with($route, 'index.php') && preg_match('/^($|[?#])/', $address) === 1
            ? Uri::root(true) . "/$address"
            : $address;
    }
}
