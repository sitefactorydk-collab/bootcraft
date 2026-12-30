<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp;

use JsonException;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\Registry;
use stdClass;

/**
 * The elements of a page while an assistant works on them. It only saves the assistant work, such as making up ids.
 * It checks nothing: PageReader does that when the page is saved or shown.
 *
 * Elements are objects here, not arrays, because arrays do not tell {} from [].
 */
final class PageContent
{
    private const DEPTH = 64;

    /** Holds the top level of the page, so that it can be used like any other list of elements. */
    private readonly stdClass $page;

    /**
     * @param array<mixed> $elements
     */
    private function __construct(private readonly Registry $registry, array $elements)
    {
        $this->page = (object) ['children' => $elements];
    }

    /**
     * @param array<mixed> $elements Elements from an assistant. Only "type" is needed.
     */
    public static function fromElements(Registry $registry, array $elements): self
    {
        $content = new self($registry, $elements);
        $content->complete($content->page->children);

        return $content;
    }

    /**
     * @param string $json A page from PageReader.
     *
     * @throws JsonException
     */
    public static function fromJson(Registry $registry, string $json): self
    {
        return new self($registry, json_decode($json, false, self::DEPTH, JSON_THROW_ON_ERROR)->root);
    }

    public function toJson(): string
    {
        return json_encode(
            ['schemaVersion' => Page::SCHEMA_VERSION, 'root' => $this->page->children],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * @return array<mixed>
     */
    public function elements(): array
    {
        return $this->page->children;
    }

    /**
     * Carries out the changes in order.
     *
     * @param stdClass[] $operations As described by Tools.
     *
     * @throws Refused
     */
    public function edit(array $operations): void
    {
        foreach ($operations as $i => $operation) {
            try {
                match ($operation->op) {
                    'set'    => $this->set($operation),
                    'add'    => $this->add($operation),
                    'move'   => $this->move($operation),
                    'remove' => $this->take($this->need($operation, 'id')),
                };
            } catch (Refused $e) {
                throw new Refused("operations/$i: {$e->getMessage()} Nothing was changed.");
            }
        }
    }

    private function set(stdClass $operation): void
    {
        $element = $this->element($this->need($operation, 'id'));

        if (!$element->props instanceof stdClass) {
            throw new Refused('The "props" of an element must be an object.');
        }

        if (!isset($operation->styles)) {
            $this->need($operation, 'props');
        }

        foreach (get_object_vars($operation->props ?? new stdClass()) as $name => $value) {
            $element->props->$name = $value;
        }

        // PageReader refuses anything that is not an object, and leaves out what is empty.
        $styles = is_object($element->styles ?? null) ? get_object_vars($element->styles) : [];
        $styles = array_merge($styles, get_object_vars($operation->styles ?? new stdClass()));
        $styles = array_filter($styles, static fn (mixed $value): bool => $value !== null);

        if ($styles === []) {
            unset($element->styles);
        } else {
            $element->styles = (object) $styles;
        }
    }

    private function add(stdClass $operation): void
    {
        $new = [$this->need($operation, 'element')];
        $this->complete($new);
        $this->insert($new[0], $operation);
    }

    private function move(stdClass $operation): void
    {
        $id = $this->need($operation, 'id');

        if (isset($operation->parent) && $this->find($operation->parent, $this->element($id)) !== null) {
            throw new Refused('An element cannot be moved into itself.');
        }

        $this->insert($this->take($id), $operation);
    }

    /**
     * @param mixed $element What to put into the list of elements that the operation names.
     */
    private function insert(mixed $element, stdClass $operation): void
    {
        $parent = isset($operation->parent) ? $this->element($operation->parent) : $this->page;
        $list   = $parent->children;
        array_splice($list, $operation->index ?? count($list), 0, [$element]);
        $parent->children = $list;
    }

    private function take(string $id): stdClass
    {
        $element = $this->element($id);
        $parent  = $this->parentOf($element, $this->page);

        $parent->children = array_values(array_filter(
            $parent->children,
            static fn (mixed $child): bool => $child !== $element
        ));

        return $element;
    }

    private function need(stdClass $operation, string $key): mixed
    {
        return $operation->$key ?? throw new Refused("\"$operation->op\" needs \"$key\".");
    }

    private function element(string $id): stdClass
    {
        return $this->find($id, $this->page) ?? throw new Refused("There is no element with the id \"$id\".");
    }

    /**
     * Looks at an element and everything inside it.
     */
    private function find(string $id, stdClass $in): ?stdClass
    {
        if (($in->id ?? null) === $id) {
            return $in;
        }

        foreach ($in->children as $child) {
            if ($child instanceof stdClass && is_array($child->children ?? null)) {
                $found = $this->find($id, $child);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function parentOf(stdClass $element, stdClass $in): ?stdClass
    {
        foreach ($in->children as $child) {
            if ($child === $element) {
                return $in;
            }

            $found = $child instanceof stdClass && is_array($child->children ?? null)
                ? $this->parentOf($element, $child)
                : null;

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Fills in what an assistant may leave out.
     *
     * @param array<mixed> $elements
     */
    private function complete(array $elements, int $depth = 1): void
    {
        foreach ($elements as $element) {
            // PageReader refuses anything else, and says why.
            if (!$element instanceof stdClass || $depth > self::DEPTH) {
                continue;
            }

            $type = $element->type ?? null;

            $element->id       ??= bin2hex(random_bytes(5));
            $element->version  ??= is_string($type) ? $this->registry->get($type)->version ?? 1 : 1;
            $element->props    ??= new stdClass();
            $element->children ??= [];

            if (is_array($element->children)) {
                $this->complete($element->children, $depth + 1);
            }
        }
    }
}
