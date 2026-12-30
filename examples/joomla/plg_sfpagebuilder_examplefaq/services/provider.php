<?php

/**
 * @package    Example FAQ
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Example\Plugin\SFPageBuilder\Examplefaq\Extension\Examplefaq;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static fn (): PluginInterface => new Examplefaq(
                (array) PluginHelper::getPlugin('sfpagebuilder', 'examplefaq')
            )
        );
    }
};
