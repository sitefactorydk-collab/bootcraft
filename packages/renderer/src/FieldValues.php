<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

/**
 * The custom fields that the CMS keeps for what a layout belongs to, such as the price of an article.
 */
interface FieldValues
{
    /**
     * @param string $name Never empty.
     *
     * @return string HTML as visitors get it. Nothing checks or escapes it again, so the CMS must do that. It is empty
     *                if there is no such field, if it has no value, or if this visitor may not see it.
     */
    public function field(string $name, bool $withLabel): string;
}
