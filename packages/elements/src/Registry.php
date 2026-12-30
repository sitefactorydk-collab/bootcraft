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

        $directory = dirname(__DIR__) . '/definitions';

        foreach (self::filesIn($directory) as $file) {
            $definition = Definition::fromFile("$directory/$file");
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
     * The same elements, with this one added, or in the place of the one with its type. For trying it out.
     */
    public function with(Definition $definition): self
    {
        $changed = clone $this;
        $changed->definitions[$definition->type] = $definition;

        return $changed;
    }

    /**
     * Adds every element in a folder: one JSON file for each.
     *
     * @param null|callable(InvalidDefinition): void $onProblem Gets the mistakes. The elements without one are added.
     *                                                          By default, a mistake is thrown and none is added.
     */
    public function addDirectory(string $directory, ?callable $onProblem = null): void
    {
        $extended = clone $this;

        foreach (self::filesIn($directory) as $file) {
            try {
                $definition = Definition::fromFile("$directory/$file");

                if (str_starts_with($definition->type, CustomElement::VENDOR . '/')) {
                    throw new InvalidDefinition("$definition->type: the vendor name " . CustomElement::VENDOR
                        . ' is reserved for elements that are made on the website');
                }

                $extended->add($definition);
            } catch (InvalidDefinition $e) {
                $onProblem === null ? throw $e : $onProblem($e);
            }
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
     * @return string[]
     */
    private static function filesIn(string $directory): array
    {
        if (!is_dir($directory)) {
            throw new InvalidDefinition("$directory is not a folder");
        }

        return array_values(array_filter(
            scandir($directory) ?: [],
            static fn (string $file): bool => str_ends_with($file, '.json')
        ));
    }
}
