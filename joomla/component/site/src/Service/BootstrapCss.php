<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Site\Service;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\BeforeCompileHeadEvent;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\DispatcherInterface;

defined('_JEXEC') or die;

/**
 * Loads Joomla's own Bootstrap CSS if the options ask for it or, by default, if the template does not bring it.
 */
final class BootstrapCss
{
    private const ASSET = 'bootstrap.css';

    /**
     * A style sheet with all of these contains Bootstrap 5: the grid, buttons and text classes. "end" instead of
     * "right" tells it from Bootstrap 4. Class names are used, because templates may rename the CSS variables.
     */
    private const SIGNS = ['.container-fluid', '.col-md-6', '.btn-outline-primary', '.text-md-end'];

    public static function apply(HtmlDocument $document, string $setting, DispatcherInterface $dispatcher): void
    {
        if ($setting === 'never') {
            return;
        }

        if ($setting === 'always') {
            self::load($document);

            return;
        }

        // The template adds its style sheets after the page is rendered, so this has to wait until the head is made.
        $dispatcher->addListener(
            'onBeforeCompileHead',
            static function (BeforeCompileHeadEvent $event): void {
                $document = $event->getDocument();

                if ($document instanceof HtmlDocument) {
                    self::complete($document, 'auto');
                }
            }
        );
    }

    /**
     * The same, but for when the head is being made, and all style sheets are known.
     */
    public static function complete(HtmlDocument $document, string $setting): void
    {
        if ($setting === 'always' || ($setting !== 'never' && !self::isPresent($document))) {
            self::load($document);
        }
    }

    /**
     * Bootstrap goes before all other style sheets, so that the template can still change it.
     */
    private static function load(HtmlDocument $document): void
    {
        $assets = $document->getWebAssetManager();
        $assets->useStyle(self::ASSET);
        $assets->getAsset('style', self::ASSET)->setOption('weight', -1000);
    }

    private static function isPresent(HtmlDocument $document): bool
    {
        // Older templates do not use the Web Asset Manager.
        $addresses = array_keys($document->_styleSheets);

        foreach ($document->getWebAssetManager()->getAssets('style') as $asset) {
            if ($asset->getName() === self::ASSET) {
                return true;
            }

            $addresses[] = $asset->getUri();
        }

        foreach (array_filter($addresses) as $address) {
            if (self::holdsBootstrap($address)) {
                return true;
            }
        }

        return false;
    }

    private static function holdsBootstrap(string $address): bool
    {
        $path = (string) preg_replace('/[?#].*$/s', '', $address);
        $root = Uri::root();
        $base = Uri::root(true) . '/';

        if (str_starts_with($path, $root)) {
            $path = substr($path, strlen($root));
        } elseif (str_starts_with($path, $base) && !str_starts_with($path, '//')) {
            $path = substr($path, strlen($base));
        } elseif (preg_match('#^([a-z][a-z0-9+.-]*:)?//#i', $path)) {
            // A file on another server cannot be read, so its name has to do.
            return preg_match('#/bootstrap(\.rtl)?(\.min)?\.css$#i', $path) === 1;
        }

        $file = JPATH_ROOT . '/' . rawurldecode($path);
        $css  = is_file($file) ? (string) file_get_contents($file) : '';

        foreach (self::SIGNS as $sign) {
            if (!str_contains($css, $sign)) {
                return false;
            }
        }

        return true;
    }
}
