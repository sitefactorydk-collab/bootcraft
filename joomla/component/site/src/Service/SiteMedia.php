<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Site\Service;

use Joomla\CMS\Uri\Uri;
use Sitefactory\SFPageBuilder\Renderer\MediaResolver;

defined('_JEXEC') or die;

/**
 * Files are stored with their place below the website, such as "images/photo.jpg". A page can have an address with any
 * number of folders, so they get the path of the website in front.
 */
final class SiteMedia implements MediaResolver
{
    public function resolveMedia(string $address): string
    {
        return preg_match('~^([a-z][a-z0-9+.-]*:|/)~i', $address) ? $address : self::root() . "/$address";
    }

    /**
     * The path of the website, without a slash at the end. The administration and the API have paths of their own.
     */
    private static function root(): string
    {
        return rtrim((string) parse_url(Uri::root(), PHP_URL_PATH), '/');
    }
}
