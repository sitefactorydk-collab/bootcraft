<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Ai;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Sitefactory\Bootcraft\Mcp\OAuth\Addresses;
use Sitefactory\Bootcraft\Mcp\OAuth\AuthorizationServer;
use Sitefactory\Bootcraft\Mcp\OAuth\TrustedApps;

defined('_JEXEC') or die;

/**
 * Decides whether AI apps may connect at all, and for whom. It is asked again on every request.
 */
abstract class Gate
{
    public static function isOn(): bool
    {
        return (int) ComponentHelper::getParams('com_bootcraft')->get('ai_access', 0) === 1;
    }

    /**
     * Keys must not travel unencrypted. A test site on the same computer may.
     */
    public static function isSecure(): bool
    {
        $uri = Uri::getInstance();

        return $uri->isSsl() || in_array($uri->getHost(), ['localhost', '127.0.0.1', '[::1]'], true);
    }

    /**
     * An app can do the same as the user in the administration, so the user needs access to it, too.
     */
    public static function admits(User $user): bool
    {
        return $user->id > 0
            && !$user->guest
            && !$user->block
            && !$user->requireReset
            // Joomla writes "0" or nothing if the user is activated.
            && in_array(trim((string) $user->activation), ['', '0'], true)
            && $user->authorise('core.login.admin')
            && $user->authorise('core.manage', 'com_bootcraft')
            && $user->authorise('ai.connect', 'com_bootcraft');
    }

    /**
     * Always with index.php, so that it works whether or not the site rewrites its addresses.
     */
    public static function addresses(): Addresses
    {
        return new Addresses(Uri::root() . 'api/index.php/v1/bootcraft');
    }

    public static function authorizationServer(DatabaseInterface $db): AuthorizationServer
    {
        return new AuthorizationServer(
            self::addresses(),
            new ConnectionStore($db),
            (string) Factory::getApplication()->get('secret'),
            time(),
            new TrustedApps(new AppDocumentLoader(), self::trustedDomains())
        );
    }

    /**
     * @return string[]
     */
    private static function trustedDomains(): array
    {
        $options = ComponentHelper::getParams('com_bootcraft');

        return AppDocumentLoader::isPossible() && (int) $options->get('ai_described_apps', 1) === 1
            ? TrustedApps::readDomains((string) $options->get('ai_apps', implode(',', TrustedApps::DOMAINS)))
            : [];
    }
}
