<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

/**
 * Turns the stored address of an image or another file into the one that visitors get. A CMS uses this, because an
 * address such as images/photo.jpg must work on every page of the website.
 */
interface MediaResolver
{
    /**
     * @param string $address A checked address, never empty.
     *
     * @return string Not escaped. The renderer checks it again and escapes it.
     */
    public function resolveMedia(string $address): string;
}
