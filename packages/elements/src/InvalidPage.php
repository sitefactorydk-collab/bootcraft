<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use RuntimeException;

/**
 * Page JSON was rejected.
 */
final class InvalidPage extends RuntimeException
{
    /**
     * @param Problem[] $problems Everything that is wrong, so it can be fixed in one go.
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode("\n", array_map('strval', $problems)));
    }
}
