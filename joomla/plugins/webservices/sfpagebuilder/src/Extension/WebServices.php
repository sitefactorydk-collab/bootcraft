<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Plugin\WebServices\Extension;

use Joomla\CMS\Event\Application\BeforeApiRouteEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Joomla\Router\Route;

defined('_JEXEC') or die;

/**
 * Gives Joomla the addresses that AI apps use. Everything else happens in the component.
 */
final class WebServices extends CMSPlugin implements SubscriberInterface
{
    private const BASE = 'v1/sfpagebuilder/';

    public static function getSubscribedEvents(): array
    {
        return ['onBeforeApiRoute' => 'addRoutes'];
    }

    public function addRoutes(BeforeApiRouteEvent $event): void
    {
        $router = $event->getRouter();

        if (!str_starts_with(ltrim($router->getRoutePath(), '/'), self::BASE)) {
            return;
        }

        // Joomla refuses requests that do not say which format they accept. Our answers have only one.
        $this->getApplication()->getInput()->server->set('HTTP_ACCEPT', 'application/json');

        // "public" means that Joomla does not check a login. The component checks the keys of the app instead.
        $options = ['component' => 'com_sfpagebuilder', 'public' => true, 'format' => ['application/json']];
        $router->addRoutes(array_map(
            static fn (array $route): Route => new Route([$route[0]], self::BASE . $route[1], $route[2], [], $options),
            [
                ['POST', 'mcp', 'ai.mcp'],
                ['GET', 'mcp', 'ai.mcp'],
                ['DELETE', 'mcp', 'ai.mcp'],
                ['GET', '.well-known/oauth-protected-resource', 'ai.resourceMetadata'],
                ['GET', '.well-known/oauth-authorization-server', 'ai.serverMetadata'],
                ['GET', '.well-known/openid-configuration', 'ai.serverMetadata'],
                ['GET', 'oauth/keys', 'ai.keys'],
                ['GET', 'oauth/authorize', 'ai.authorize'],
                ['POST', 'oauth/register', 'ai.register'],
                ['POST', 'oauth/token', 'ai.token'],
            ]
        ));
    }
}
