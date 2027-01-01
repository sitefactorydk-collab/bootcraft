<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Sitefactory\Bootcraft\Plugin\System\Extension\Bootcraft;

// During an update, this plugin can already be on while Joomla does not know its namespace yet, because PHP keeps the
// old list for some seconds. Every page of the website would show an error.
JLoader::registerNamespace('Sitefactory\\Bootcraft\\Plugin\\System', dirname(__DIR__) . '/src');

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (Container $container): PluginInterface {
                $plugin = new Bootcraft((array) PluginHelper::getPlugin('system', 'bootcraft'));
                $plugin->setApplication(Factory::getApplication());
                $plugin->setDatabase($container->get(DatabaseInterface::class));

                return $plugin;
            }
        );
    }
};
