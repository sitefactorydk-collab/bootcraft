<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Mcp\OAuth;

use JsonException;
use Sitefactory\Bootcraft\Mcp\Refused;

/**
 * An AI app that wants to connect. There are two ways to make itself known, and neither gives any access. Only a user
 * can do that.
 *
 * - The app publishes a description of itself, and its id is the address of it. See TrustedApps.
 * - The app registers here, without a login. To keep strangers from filling the database, nothing is stored: the id
 *   that the app gets is its own data, signed by us.
 */
final class Client
{
    private const MAX_NAME = 80;

    private const MAX_ADDRESSES = 10;

    private const MAX_LENGTH = 1500;

    /**
     * @param string[]    $redirectUris
     * @param string|null $domain       Where the app publishes its description. Null if it has registered here, and
     *                                  then anybody can have made up its name.
     */
    private function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly array $redirectUris,
        public readonly ?string $domain = null
    ) {
    }

    /**
     * @throws Refused If the app may not register like this.
     */
    public static function register(mixed $name, mixed $redirectUris, string $secret): self
    {
        if (!is_array($redirectUris) || !array_is_list($redirectUris) || $redirectUris === []) {
            throw new Refused('redirect_uris must be a list with at least one address');
        }

        if (count($redirectUris) > self::MAX_ADDRESSES) {
            throw new Refused('There are too many redirect_uris');
        }

        foreach ($redirectUris as $uri) {
            if (!is_string($uri) || !self::isAllowed($uri)) {
                throw new Refused('Every address in redirect_uris must use https, or http on localhost');
            }
        }

        $name = self::cleanName($name);
        $data = self::encode((string) json_encode(
            [$name, $redirectUris],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        ));
        $id   = $data . '.' . self::sign($data, $secret);

        if (strlen($id) > self::MAX_LENGTH) {
            throw new Refused('redirect_uris are too long');
        }

        return new self($id, $name, $redirectUris);
    }

    /**
     * @throws Refused If the id is not from us.
     */
    public static function fromId(string $id, string $secret): self
    {
        [$data, $signature] = explode('.', $id, 2) + [1 => ''];

        if (strlen($id) > self::MAX_LENGTH || !hash_equals(self::sign($data, $secret), $signature)) {
            throw new Refused('This app is not registered here. Remove the connection in the app and add it again.');
        }

        try {
            [$name, $redirectUris] = json_decode(self::decode($data), true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new Refused('This app is not registered here.');
        }

        return new self($id, $name, $redirectUris);
    }

    /**
     * @param string $id   The address of the description, which TrustedApps has checked.
     * @param string $json What was found there.
     *
     * @throws Refused
     */
    public static function fromDocument(string $id, string $json): self
    {
        $data = json_decode($json, true, 16);

        // Somebody could have copied the description of another app.
        if (!is_array($data) || ($data['client_id'] ?? null) !== $id) {
            throw new Refused('The address of the app has no valid description of it (client_id).');
        }

        if (isset($data['client_secret']) || isset($data['client_secret_expires_at'])) {
            throw new Refused('The description of the app holds a secret, which is not allowed.');
        }

        // We check no signatures of apps, and say so in our own description. The app must agree to that.
        $methods = $data['token_endpoint_auth_methods_supported'] ?? [$data['token_endpoint_auth_method'] ?? 'none'];

        if (!is_array($methods) || !in_array('none', $methods, true)) {
            throw new Refused('The app insists on a way to sign in that is not supported (auth_method).');
        }

        // An app can have others for other purposes, such as a program on a phone. They are never used here.
        $uris = is_array($data['redirect_uris'] ?? null) ? $data['redirect_uris'] : [];
        $uris = array_values(array_filter($uris, static fn (mixed $uri): bool
            => is_string($uri) && self::isAllowed($uri)));

        if ($uris === []) {
            throw new Refused('The description of the app names no address for the answer (redirect_uris).');
        }

        return new self($id, self::cleanName($data['client_name'] ?? ''), $uris, (string) parse_url($id, PHP_URL_HOST));
    }

    /**
     * An app that only has to prove which connection is its own. Nothing but the id is known.
     */
    public static function fromAddress(string $id): self
    {
        return new self($id, '', [], (string) parse_url($id, PHP_URL_HOST));
    }

    /**
     * An app on the user's own computer uses another port every time, so the port does not count there (RFC 8252).
     */
    public function mayRedirectTo(string $uri): bool
    {
        if (!self::isAllowed($uri)) {
            return false;
        }

        foreach ($this->redirectUris as $registered) {
            if (
                $registered === $uri
                || (self::isLocal($uri) && self::isLocal($registered)
                    && self::withoutPort($registered) === self::withoutPort($uri))
            ) {
                return true;
            }
        }

        return false;
    }

    public static function isLocal(string $uri): bool
    {
        return preg_match('~^http://(?:localhost|127\.0\.0\.1|\[::1\])(?::\d{1,5})?(?:[/?]|$)~D', $uri) === 1;
    }

    public static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function decode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }

    private static function isAllowed(string $uri): bool
    {
        // Only plain characters, so that the user is shown exactly the host that the browser goes to.
        return preg_match('~^[a-zA-Z0-9:/?&=%._\~+,;@!$\'()*\[\]-]+$~D', $uri) === 1
            && (self::isLocal($uri) || preg_match('~^https://[a-zA-Z0-9.-]+(?::\d{1,5})?(?:[/?]|$)~D', $uri) === 1);
    }

    /**
     * Letters that cannot be seen, or that change the direction of the text, could fake another name.
     */
    private static function cleanName(mixed $name): string
    {
        $name = is_string($name) ? (string) preg_replace('/[\p{C}\p{Z}]+/u', ' ', $name) : '';

        return trim(implode('', array_slice(preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY), 0, self::MAX_NAME)));
    }

    private static function withoutPort(string $uri): string
    {
        return (string) preg_replace('~^(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d+~', '$1', $uri);
    }

    private static function sign(string $data, string $secret): string
    {
        return self::encode(hash_hmac('sha256', "mcp-client:$data", $secret, true));
    }
}
