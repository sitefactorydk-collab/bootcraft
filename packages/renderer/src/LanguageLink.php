<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

use Sitefactory\Bootcraft\Elements\SafeUrl;

/**
 * This page in one of the languages of the website. Nothing in it is escaped.
 */
final class LanguageLink
{
    /**
     * @param string $title     The language in itself, such as "Dansk".
     * @param string $code      A short form of it, such as "DA".
     * @param string $tag       For browsers, such as "da-DK".
     * @param bool   $isCurrent Whether the visitor sees this language now.
     * @param bool   $isRtl     Whether it is written from right to left.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $code,
        public readonly string $tag,
        public readonly string $url,
        public readonly bool $isCurrent = false,
        public readonly bool $isRtl = false
    ) {
    }

    /**
     * For the editor, which makes the same HTML for the preview.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title'     => $this->title,
            'code'      => $this->code,
            'tag'       => $this->tag,
            'url'       => SafeUrl::isSafe($this->url) ? $this->url : '',
            'isCurrent' => $this->isCurrent,
            'isRtl'     => $this->isRtl,
        ];
    }
}
