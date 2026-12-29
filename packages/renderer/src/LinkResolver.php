<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

/**
 * Turns a stored address into the one that visitors get. A CMS uses this for its readable URLs.
 */
interface LinkResolver
{
    /**
     * @param string $url A checked address, never empty.
     *
     * @return string Not escaped. The renderer checks it again and escapes it.
     */
    public function resolve(string $url): string;
}
