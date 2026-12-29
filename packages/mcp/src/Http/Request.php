<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp\Http;

/**
 * An HTTP request, as the CMS received it.
 */
final class Request
{
    /** @var array<string, string> */
    private readonly array $headers;

    /**
     * @param array<string, string> $headers Name => value. Upper and lower case do not matter.
     */
    public function __construct(
        public readonly string $method,
        array $headers = [],
        public readonly string $body = ''
    ) {
        $this->headers = array_change_key_case($headers);
    }

    public function header(string $name): ?string
    {
        return isset($this->headers[$name]) ? trim($this->headers[$name]) : null;
    }
}
