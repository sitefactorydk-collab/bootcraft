<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * The screen sizes that a responsive setting can have a value for. A value applies from its size upwards.
 */
final class Breakpoint
{
    public const BASE = 'base';

    public const ALL = [self::BASE, 'sm', 'md', 'lg', 'xl', 'xxl'];

    /** Where each size begins, in px. They are those of Bootstrap 5.3. */
    public const WIDTHS = [self::BASE => 0, 'sm' => 576, 'md' => 768, 'lg' => 992, 'xl' => 1200, 'xxl' => 1400];
}
