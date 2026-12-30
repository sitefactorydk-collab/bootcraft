<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use stdClass;

/**
 * One element on a page. Only PageReader creates it, so its settings are checked and complete.
 */
final class Node
{
    /**
     * @param array<string, mixed>      $props
     * @param Node[]                    $children
     * @param stdClass|null             $unavailable The saved element exactly as it was, if it cannot be used now.
     * @param Problem|null              $reason      Why not, if its add-on is there but does not fit what was saved.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly int $version,
        public readonly array $props,
        public readonly array $children,
        public readonly ?stdClass $unavailable = null,
        public readonly ?Problem $reason = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->unavailable !== null) {
            return (array) $this->unavailable;
        }

        return [
            'id'       => $this->id,
            'type'     => $this->type,
            'version'  => $this->version,
            'props'    => $this->props === [] ? new stdClass() : $this->props,
            'children' => array_map(static fn (self $child): array => $child->toArray(), $this->children),
        ];
    }
}
