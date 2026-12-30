<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

/**
 * What an add-on can do with PHP when visitors get one of its elements. The template still makes the HTML, so that the
 * preview in the editor shows the same. Both methods do nothing by default.
 *
 * If one of them throws, the element is shown as the template alone makes it.
 */
abstract class ElementOutput
{
    /**
     * Changes the settings before the template uses them. The template still escapes them.
     *
     * @param array<string, mixed> $props All settings of the element.
     *
     * @return array<string, mixed> The same settings with other values. Those that are missing stay as they were.
     */
    public function prepare(array $props, ElementContext $context): array
    {
        return $props;
    }

    /**
     * Adds to the HTML, or replaces it. Nothing checks or escapes the result: that is up to the add-on.
     *
     * @param string               $html  What the template has made.
     * @param array<string, mixed> $props What prepare() has returned.
     */
    public function finish(string $html, array $props, ElementContext $context): string
    {
        return $html;
    }
}
