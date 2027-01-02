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
 * One entry of a menu. Nothing in it is escaped.
 */
final class MenuEntry
{
    /**
     * @param string          $url       As visitors get it. Empty for an entry that only holds others, or is only text.
     * @param bool            $isCurrent Whether it leads to the page that the visitor sees.
     * @param bool            $isActive  Whether the page belongs to it, such as an article of its category.
     * @param bool            $newTab    Whether it opens in a new tab.
     * @param list<MenuEntry> $entries   What is below it.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $url = '',
        public readonly bool $isCurrent = false,
        private readonly bool $isActive = false,
        public readonly bool $newTab = false,
        public readonly array $entries = []
    ) {
    }

    /**
     * Whether the page belongs to it, or to an entry below it.
     */
    public function isActive(): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry->isActive()) {
                return true;
            }
        }

        return $this->isCurrent || $this->isActive;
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
            'url'       => SafeUrl::isSafe($this->url) ? $this->url : '',
            'isCurrent' => $this->isCurrent,
            'isActive'  => $this->isActive(),
            'newTab'    => $this->newTab,
            'entries'   => array_map(static fn (self $entry): array => $entry->toArray(), $this->entries),
        ];
    }
}
