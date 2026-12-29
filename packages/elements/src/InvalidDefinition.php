<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use InvalidArgumentException;

/**
 * An element definition contains a mistake. The message says where and what.
 */
final class InvalidDefinition extends InvalidArgumentException
{
}
