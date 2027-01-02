<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

/**
 * The menus of the website. The CMS knows them, and decides what this visitor may see.
 */
interface Navigation
{
    /**
     * @param string $name Never empty.
     *
     * @return list<MenuEntry> The entries of the first level. Empty if there is no such menu.
     */
    public function menu(string $name): array;

    /**
     * The address of the home page, in the language of the visitor. Not escaped.
     */
    public function home(): string;
}
