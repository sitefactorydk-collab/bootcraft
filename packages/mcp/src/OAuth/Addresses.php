<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp\OAuth;

/**
 * The addresses that AI apps use. All are below one address, which the CMS chooses.
 */
final class Addresses
{
    /**
     * @param string $base Without a slash at the end. It also names this server ("issuer").
     */
    public function __construct(public readonly string $base)
    {
    }

    /**
     * What the user enters in the AI app.
     */
    public function server(): string
    {
        return "$this->base/mcp";
    }

    public function resourceMetadata(): string
    {
        return "$this->base/.well-known/oauth-protected-resource";
    }

    public function authorize(): string
    {
        return "$this->base/oauth/authorize";
    }

    public function token(): string
    {
        return "$this->base/oauth/token";
    }

    public function register(): string
    {
        return "$this->base/oauth/register";
    }

    public function keys(): string
    {
        return "$this->base/oauth/keys";
    }
}
