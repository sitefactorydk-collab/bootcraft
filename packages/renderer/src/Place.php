<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

/**
 * Where an element is: inside which one, and its place among those next to it. Elements that visitors do not get do not
 * count.
 */
final class Place
{
    /**
     * @param string|null $parent   The id of the element around it. Null at the top level of the page.
     * @param int         $position From 0.
     */
    public function __construct(public readonly ?string $parent = null, public readonly int $position = 0)
    {
    }

    /**
     * Of several tabs or slides, visitors see the first one at the beginning. The editor shows the one that somebody
     * works on.
     */
    public function isCurrent(): bool
    {
        return $this->position === 0;
    }
}
