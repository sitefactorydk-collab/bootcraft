<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Component\Router\RouterFactoryInterface;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\Extension\Service\Provider\RouterFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Sitefactory\SFPageBuilder\Administrator\Extension\SFPageBuilderComponent;

// Joomla registers the namespaces for the administration and the site. These three hold the code shared by every CMS.
JLoader::registerNamespace('Sitefactory\\SFPageBuilder\\Elements', dirname(__DIR__) . '/packages/elements/src');
JLoader::registerNamespace('Sitefactory\\SFPageBuilder\\Renderer', dirname(__DIR__) . '/packages/renderer/src');
JLoader::registerNamespace('Sitefactory\\SFPageBuilder\\Mcp', dirname(__DIR__) . '/packages/mcp/src');

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new MVCFactory('\\Sitefactory\\SFPageBuilder'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\Sitefactory\\SFPageBuilder'));
        $container->registerServiceProvider(new RouterFactory('\\Sitefactory\\SFPageBuilder'));

        $container->set(
            ComponentInterface::class,
            static function (Container $container): ComponentInterface {
                $component = new SFPageBuilderComponent($container->get(ComponentDispatcherFactoryInterface::class));
                $component->setMVCFactory($container->get(MVCFactoryInterface::class));
                $component->setRouterFactory($container->get(RouterFactoryInterface::class));

                return $component;
            }
        );
    }
};
