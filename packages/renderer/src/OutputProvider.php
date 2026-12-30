<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

/**
 * Finds the PHP that an add-on brings for the output of an element.
 */
interface OutputProvider
{
    /**
     * @param string $type The type of the element, such as "vendor/faq".
     *
     * @return ElementOutput|null Null if the template is enough.
     */
    public function getOutput(string $type): ?ElementOutput;
}
