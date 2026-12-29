<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp;

use RuntimeException;

/**
 * Something was not done. The message says why and what to do instead. It is shown to the AI or the user.
 */
final class Refused extends RuntimeException
{
}
