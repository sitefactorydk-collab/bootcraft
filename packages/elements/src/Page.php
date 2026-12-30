<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * A checked page. Only PageReader creates it.
 */
final class Page
{
    /**
     * Version of the page format itself. The settings of each element have their own version.
     */
    public const SCHEMA_VERSION = 1;

    /**
     * Elements that may stand at the top level of a page.
     */
    public const ROOT = ['section'];

    /**
     * @param Node[] $root
     */
    public function __construct(public readonly array $root)
    {
    }

    /**
     * Types on this page that are not available, for example because an add-on is switched off.
     *
     * @return string[]
     */
    public function unavailableTypes(): array
    {
        return $this->typesOf(static fn (Node $node): bool => $node->unavailable !== null);
    }

    /**
     * Types that visitors see. A CMS uses this to load only the files that the page needs.
     *
     * @return string[]
     */
    public function types(): array
    {
        return $this->typesOf(static fn (Node $node): bool => $node->unavailable === null);
    }

    /**
     * @param callable(Node): bool $isWanted
     *
     * @return string[]
     */
    private function typesOf(callable $isWanted): array
    {
        $types = [];
        $queue = $this->root;

        while ($queue !== []) {
            $node = array_pop($queue);

            if ($isWanted($node)) {
                $types[$node->type] = true;
            }

            array_push($queue, ...$node->children);
        }

        ksort($types);

        return array_keys($types);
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
