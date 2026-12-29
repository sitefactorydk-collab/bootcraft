<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

/**
 * The elements that are available on a site: our own, and those that add-ons bring.
 */
final class Registry
{
    /** @var array<string, Definition> */
    private array $definitions = [];

    private function __construct()
    {
    }

    /**
     * A registry with only the elements that belong to the page builder itself.
     */
    public static function builtIn(): self
    {
        $registry = new self();

        foreach (self::definitionsIn(dirname(__DIR__) . '/definitions') as $definition) {
            $registry->definitions[$definition->type] = $definition;
        }

        return $registry;
    }

    /**
     * Adds an element from an add-on. Its type needs a vendor name, such as "vendor/faq", so that it can never
     * replace one of our own elements, now or later.
     */
    public function add(Definition $definition): void
    {
        if (!str_contains($definition->type, '/')) {
            throw new InvalidDefinition("$definition->type: the type needs a vendor name, as in \"vendor/name\"");
        }

        if (isset($this->definitions[$definition->type])) {
            throw new InvalidDefinition("$definition->type: this type exists already");
        }

        $this->definitions[$definition->type] = $definition;
    }

    /**
     * Adds every element in a folder: one JSON file for each. Either all are added or none.
     */
    public function addDirectory(string $directory): void
    {
        $extended = clone $this;

        foreach (self::definitionsIn($directory) as $definition) {
            $extended->add($definition);
        }

        $this->definitions = $extended->definitions;
    }

    public function get(string $type): ?Definition
    {
        return $this->definitions[$type] ?? null;
    }

    /**
     * @return array<string, Definition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * @return Definition[]
     */
    private static function definitionsIn(string $directory): array
    {
        if (!is_dir($directory)) {
            throw new InvalidDefinition("$directory is not a folder");
        }

        $files = array_filter(
            scandir($directory) ?: [],
            static fn (string $file): bool => str_ends_with($file, '.json')
        );

        return array_map(
            static fn (string $file): Definition => Definition::fromFile("$directory/$file"),
            array_values($files)
        );
    }
}
