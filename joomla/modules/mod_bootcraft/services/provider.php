<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Extension\Service\Provider\Module;
use Joomla\CMS\Extension\Service\Provider\ModuleDispatcherFactory;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

// During an update, Joomla may not know this namespace yet, because PHP keeps the old list for some seconds.
JLoader::registerNamespace('Sitefactory\\Bootcraft\\Module\\Layout\\Site', dirname(__DIR__) . '/src');

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new ModuleDispatcherFactory('\\Sitefactory\\Bootcraft\\Module\\Layout'));
        $container->registerServiceProvider(new Module());
    }
};
