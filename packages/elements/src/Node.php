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
     * @param array<string, mixed>|null $unavailable The saved element exactly as it was, if it cannot be used now.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly int $version,
        public readonly array $props,
        public readonly array $children,
        public readonly ?array $unavailable = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->unavailable !== null) {
            return self::withObjects($this->unavailable);
        }

        return [
            'id'       => $this->id,
            'type'     => $this->type,
            'version'  => $this->version,
            'props'    => $this->props === [] ? new stdClass() : $this->props,
            'children' => array_map(static fn (self $child): array => $child->toArray(), $this->children),
        ];
    }

    /**
     * PHP would write empty settings as [] instead of {}.
     *
     * @param array<string, mixed> $node
     *
     * @return array<string, mixed>
     */
    private static function withObjects(array $node): array
    {
        if (($node['props'] ?? null) === []) {
            $node['props'] = new stdClass();
        }

        if (is_array($node['children'] ?? null)) {
            $node['children'] = array_map(
                static fn (mixed $child): mixed => is_array($child) ? self::withObjects($child) : $child,
                $node['children']
            );
        }

        return $node;
    }
}
