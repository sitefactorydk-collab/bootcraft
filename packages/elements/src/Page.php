<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements;

/**
 * A checked page. Only PageReader creates it.
 */
final class Page
{
    /**
     * Version of the page format itself. The settings of each element have their own version.
     *
     * 1: up to 0.9. 2: elements can have "styles".
     */
    public const SCHEMA_VERSION = 2;

    /**
     * Elements that may stand at the top level of a page.
     */
    public const ROOT = ['section'];

    /**
     * @param Node[] $root
     * @param string $idPrefix See withIdPrefix().
     */
    public function __construct(public readonly array $root, public readonly string $idPrefix = '')
    {
    }

    /**
     * For content that stands next to other content, such as a widget beside a page. A copy of it has the same ids, and
     * everything that refers to an id would then reach the wrong one: styles, tabs, windows and labels.
     *
     * Only for showing it. What is stored keeps its ids.
     *
     * @param string $prefix Letters, digits and hyphens, beginning with a letter, such as "m12-".
     */
    public function withIdPrefix(string $prefix): self
    {
        return new self(
            array_map(static fn (Node $node): Node => $node->withIdPrefix($prefix), $this->root),
            $prefix . $this->idPrefix
        );
    }

    /**
     * Types on this page that are not available, for example because an add-on is switched off.
     *
     * @return string[]
     */
    public function unavailableTypes(): array
    {
        return self::typesOf($this->unavailable());
    }

    /**
     * The elements that are not available. They are kept, but not shown.
     *
     * @return Node[]
     */
    public function unavailable(): array
    {
        return $this->find(static fn (Node $node): bool => $node->unavailable !== null);
    }

    /**
     * Types that visitors see. A CMS uses this to load only the files that the page needs.
     *
     * @return string[]
     */
    public function types(): array
    {
        return self::typesOf($this->find(static fn (Node $node): bool => $node->unavailable === null));
    }

    /**
     * @param callable(Node): bool $isWanted
     *
     * @return Node[]
     */
    private function find(callable $isWanted): array
    {
        $found = [];
        $queue = $this->root;

        while ($queue !== []) {
            $node = array_pop($queue);

            if ($isWanted($node)) {
                $found[] = $node;
            }

            array_push($queue, ...$node->children);
        }

        return $found;
    }

    /**
     * @param Node[] $nodes
     *
     * @return string[]
     */
    private static function typesOf(array $nodes): array
    {
        $types = array_unique(array_map(static fn (Node $node): string => $node->type, $nodes));
        sort($types);

        return $types;
    }

    /**
     * The page as it should be stored.
     */
    public function toJson(): string
    {
        return json_encode(
            [
                'schemaVersion' => self::SCHEMA_VERSION,
                'root'          => array_map(static fn (Node $node): array => $node->toArray(), $this->root),
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }
}
