<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

/**
 * For content that has no custom fields.
 */
final class NoFields implements FieldValues
{
    public function field(string $name, bool $withLabel): string
    {
        return '';
    }
}
