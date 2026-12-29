<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Sitefactory\SFPageBuilder\Plugin\WebServices\Extension\WebServices;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (): PluginInterface {
                $plugin = new WebServices((array) PluginHelper::getPlugin('webservices', 'sfpagebuilder'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
