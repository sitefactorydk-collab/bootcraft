<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use Stringable;

/**
 * One reason why page JSON was rejected.
 */
final class Problem implements Stringable
{
    /**
     * @param string $path    JSON Pointer to the place, for example /root/0/props/level.
     * @param string $code    Fixed name of the kind of problem, so a CMS can show its own translated text.
     * @param string $message Explanation in English, for developers and AI assistants.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $code,
        public readonly string $message
    ) {
    }

    public function __toString(): string
    {
        return ($this->path === '' ? '(page)' : $this->path) . ': ' . $this->message;
    }
}
