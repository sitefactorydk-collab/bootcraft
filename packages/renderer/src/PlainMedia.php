<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

/**
 * Uses every address as it is stored.
 */
final class PlainMedia implements MediaResolver
{
    public function resolveMedia(string $address): string
    {
        return $address;
    }
}
