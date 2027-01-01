<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Mcp\OAuth;

use Sitefactory\Bootcraft\Mcp\Refused;

/**
 * How the CMS loads the description that an app publishes about itself ("Client ID Metadata Document").
 *
 * TrustedApps has checked the domain. The loader must use https, not follow redirects, set limits for time and size,
 * and refuse addresses for which PublicAddress::is() is false.
 */
interface AppDocuments
{
    /** In bytes. Real documents have less than one thousand. */
    public const MAX_SIZE = 20_000;

    /** In seconds. */
    public const MAX_TIME = 5;

    /**
     * @param string $url What TrustedApps::isAddress() accepts.
     *
     * @return string JSON that is not checked yet.
     *
     * @throws Refused If it cannot be loaded. The user sees the reason.
     */
    public function load(string $url): string;
}
