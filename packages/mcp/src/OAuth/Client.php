<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp\OAuth;

use JsonException;
use Sitefactory\SFPageBuilder\Mcp\Refused;

/**
 * An AI app that wants to connect.
 *
 * Any app may register, without a login. To keep strangers from filling the database, nothing is stored: the id that
 * the app gets is its own data, signed by us. Registering gives no access. Only a user can do that.
 */
final class Client
{
    private const MAX_NAME = 80;

    private const MAX_ADDRESSES = 10;

    private const MAX_LENGTH = 1500;

    /**
     * @param string[] $redirectUris
     */
    private function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly array $redirectUris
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

        // Letters that cannot be seen, or that change the direction of the text, could fake another name.
        $name = is_string($name) ? (string) preg_replace('/[\p{C}\p{Z}]+/u', ' ', $name) : '';
        $name = trim(implode('', array_slice(preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY), 0, self::MAX_NAME)));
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

    private static function withoutPort(string $uri): string
    {
        return (string) preg_replace('~^(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d+~', '$1', $uri);
    }

    private static function sign(string $data, string $secret): string
    {
        return self::encode(hash_hmac('sha256', "mcp-client:$data", $secret, true));
    }
}
