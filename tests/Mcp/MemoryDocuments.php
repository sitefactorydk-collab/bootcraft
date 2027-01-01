<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Mcp;

use Sitefactory\Bootcraft\Mcp\OAuth\AppDocuments;
use Sitefactory\Bootcraft\Mcp\Refused;

/**
 * Descriptions of apps without a network, and a record of which were loaded.
 */
final class MemoryDocuments implements AppDocuments
{
    /** @var string[] */
    public array $loaded = [];

    /**
     * @param array<string, string> $documents Address => JSON.
     */
    public function __construct(private readonly array $documents)
    {
    }

    public function load(string $url): string
    {
        $this->loaded[] = $url;

        return $this->documents[$url] ?? throw new Refused("$url could not be loaded");
    }
}
