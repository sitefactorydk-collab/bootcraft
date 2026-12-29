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
}
