<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

/**
 * For places where the menus are not known.
 */
final class NoNavigation implements Navigation
{
    public function menu(string $name): array
    {
        return [];
    }

    public function home(): string
    {
        return '';
    }
}
