<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Mcp\OAuth;

/**
 * Tells addresses on the internet from those inside a network. A website must not be made to ask the latter.
 */
abstract class PublicAddress
{
    /** Ranges that PHP does not know in every version: shared, for protocols, for tests, and for groups. */
    private const NOT_PUBLIC = [
        '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/3',
        // These hold an older address inside, which could be any.
        '2002::/16', '2001::/32',
        '2001:db8::/32',
    ];

    /**
     * @param string $ip An IPv4 or IPv6 address.
     */
    public static function is(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        // All public IPv6 addresses begin with the same three bits.
        if (str_contains($ip, ':') && !self::isIn($ip, '2000::/3')) {
            return false;
        }

        foreach (self::NOT_PUBLIC as $range) {
            if (self::isIn($ip, $range)) {
                return false;
            }
        }

        return true;
    }

    private static function isIn(string $ip, string $range): bool
    {
        [$start, $bits] = explode('/', $range);
        $ip             = (string) inet_pton($ip);
        $start          = (string) inet_pton($start);

        if (strlen($ip) !== strlen($start)) {
            return false;
        }

        $bytes = intdiv((int) $bits, 8);
        $mask  = 0xFF << (8 - (int) $bits % 8) & 0xFF;

        return substr($ip, 0, $bytes) === substr($start, 0, $bytes)
            && ($mask === 0 || (ord($ip[$bytes]) & $mask) === (ord($start[$bytes]) & $mask));
    }
}
