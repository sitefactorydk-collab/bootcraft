<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Transfer;

/**
 * A saved section on its way from one website to another.
 */
final class TransferredSection
{
    /**
     * @param string $content A page with nothing but the section, as JSON.
     */
    public function __construct(public readonly string $title, public readonly string $content)
    {
    }
}
