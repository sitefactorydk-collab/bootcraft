<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Association\AssociationExtensionInterface;
use Joomla\CMS\Component\Router\RouterFactoryInterface;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\Extension\Service\Provider\RouterFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Helper\AssociationsHelper;

// Joomla registers the namespaces for the administration and the site. These four hold the code shared by every CMS.
JLoader::registerNamespace('Sitefactory\\Bootcraft\\Elements', dirname(__DIR__) . '/packages/elements/src');
JLoader::registerNamespace('Sitefactory\\Bootcraft\\Renderer', dirname(__DIR__) . '/packages/renderer/src');
JLoader::registerNamespace('Sitefactory\\Bootcraft\\Mcp', dirname(__DIR__) . '/packages/mcp/src');
JLoader::registerNamespace('Sitefactory\\Bootcraft\\Transfer', dirname(__DIR__) . '/packages/transfer/src');

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new MVCFactory('\\Sitefactory\\Bootcraft'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\Sitefactory\\Bootcraft'));
        $container->registerServiceProvider(new RouterFactory('\\Sitefactory\\Bootcraft'));

        $container->set(AssociationExtensionInterface::class, static fn () => new AssociationsHelper());

        $container->set(
            ComponentInterface::class,
            static function (Container $container): ComponentInterface {
                $component = new BootcraftComponent($container->get(ComponentDispatcherFactoryInterface::class));
                $component->setMVCFactory($container->get(MVCFactoryInterface::class));
                $component->setRouterFactory($container->get(RouterFactoryInterface::class));
                $component->setAssociationExtension($container->get(AssociationExtensionInterface::class));

                return $component;
            }
        );
    }
};
