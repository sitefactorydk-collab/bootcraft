<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

/**
 * For places without visitors.
 */
final class NoVisitorTools implements VisitorTools
{
    public function form(string $name): ?SiteForm
    {
        return null;
    }

    public function languages(): array
    {
        return [];
    }

    public function page(string $name): string
    {
        return '';
    }

    public function user(): string
    {
        return '';
    }

    public function text(string $name): string
    {
        return '';
    }
}
