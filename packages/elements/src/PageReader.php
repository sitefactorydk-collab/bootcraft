<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use JsonException;

/**
 * Turns page JSON into a checked page: it brings elements up to date, checks everything and fills in defaults.
 */
final class PageReader
{
    public const ID = '^[A-Za-z0-9_-]{1,64}$';

    private const NODE_KEYS = ['id', 'type', 'version', 'props', 'children'];

    private const MAX_BYTES = 5_000_000;

    private const MAX_ELEMENTS = 5000;

    private const MAX_DEPTH = 20;

    private const MAX_PROBLEMS = 100;

    /** @var Problem[] */
    private array $problems = [];

    /** @var array<string, true> */
    private array $ids = [];

    private int $elements = 0;

    private bool $stored = false;

    public function __construct(private readonly Registry $registry)
    {
    }

    /**
     * Reads a page that somebody wants to save. Anything unknown or invalid is refused.
     *
     * @throws InvalidPage
     */
    public function read(string $json): Page
    {
        return $this->process($json, false);
    }

    /**
     * Reads a page that was saved before. The difference from read(): an element whose type is unknown or newer
     * than ours does not make the whole page unusable. It is kept as it is, but not shown. This happens when an
     * add-on is switched off, removed or replaced by an older version.
     *
     * @throws InvalidPage
     */
    public function readStored(string $json): Page
    {
        return $this->process($json, true);
    }

    private function process(string $json, bool $stored): Page
    {
        $this->problems = [];
        $this->ids      = [];
        $this->elements = 0;
        $this->stored   = $stored;

        $root = $this->nodes($this->decode($json), '/root', null, 1);

        if ($this->problems !== []) {
            throw new InvalidPage($this->problems);
        }

        return new Page($root);
    }

    private function decode(string $json): mixed
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidPage([new Problem('', 'too_large', 'The page is larger than 5 MB')]);
        }

        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidPage([new Problem('', 'invalid_json', 'Not valid JSON: ' . $e->getMessage())]);
        }

        if (!$this->keys($data, ['schemaVersion', 'root'], '')) {
            throw new InvalidPage($this->problems);
        }

        if ($data['schemaVersion'] !== Page::SCHEMA_VERSION) {
            throw new InvalidPage([new Problem(
                '/schemaVersion',
                'unsupported_schema_version',
                'Only version ' . Page::SCHEMA_VERSION . ' of the page format is supported'
            )]);
        }

        return $data['root'];
    }

    /**
     * @return Node[]
     */
    private function nodes(mixed $data, string $path, ?Definition $parent, int $depth): array
    {
        if (!Shape::isList($data)) {
            $this->problem($path, 'invalid_structure', 'Must be a list of elements');

            return [];
        }

        if ($data !== [] && $depth > self::MAX_DEPTH) {
            $this->problem($path, 'too_deep', 'Elements are nested more than ' . self::MAX_DEPTH . ' levels deep');

            return [];
        }

        $nodes = [];

        foreach ($data as $i => $item) {
            if (++$this->elements > self::MAX_ELEMENTS) {
                $this->problem($path, 'too_many_elements', 'More than ' . self::MAX_ELEMENTS . ' elements');
                throw new InvalidPage($this->problems);
            }

            $node = $this->node($item, "$path/$i", $parent, $depth);

            if ($node !== null) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    private function node(mixed $data, string $path, ?Definition $parent, int $depth): ?Node
    {
        if (!$this->keys($data, self::NODE_KEYS, $path)) {
            return null;
        }

        ['id' => $id, 'type' => $type, 'version' => $version, 'props' => $props, 'children' => $children] = $data;

        if (!is_string($id) || !preg_match('/' . self::ID . '/D', $id)) {
            $this->problem("$path/id", 'invalid_id', 'Must have 1 to 64 letters, digits, hyphens or underscores');
        } elseif (isset($this->ids[$id])) {
            $this->problem("$path/id", 'duplicate_id', "The id $id is used more than once");
        } else {
            $this->ids[$id] = true;
        }

        $versionIsValid = is_int($version) && $version >= 1;

        if (!$versionIsValid) {
            $this->problem("$path/version", 'invalid_version', 'Must be a whole number from 1');
        }

        if (!is_string($type) || !preg_match(Definition::TYPE, $type)) {
            $this->problem("$path/type", 'unknown_type', 'This is not a valid element type');

            return null;
        }

        $definition = $this->registry->get($type);
        $isNewer    = $definition !== null && $versionIsValid && $version > $definition->version;

        if ($this->stored && $versionIsValid && is_string($id) && ($definition === null || $isNewer)) {
            return new Node($id, $type, $version, [], [], $data);
        }

        if ($definition === null) {
            $this->problem("$path/type", 'unknown_type', "There is no element of type $type");

            return null;
        }

        if ($isNewer) {
            $this->problem(
                "$path/version",
                'version_too_new',
                "$type has version $definition->version here, so version $version cannot be read"
            );
        }

        if ($parent === null ? !in_array($type, Page::ROOT, true) : !$parent->accepts($definition)) {
            $this->problem($path, 'not_allowed_here', $parent === null
                ? "$type cannot stand at the top level of a page; only " . implode(', ', Page::ROOT) . ' can'
                : "$parent->type cannot contain $type");
        }

        $checked = $versionIsValid && !$isNewer ? $this->props($props, $definition, $version, "$path/props") : [];

        return new Node(
            is_string($id) ? $id : '',
            $type,
            $definition->version,
            $checked,
            $this->nodes($children, "$path/children", $definition, $depth + 1)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function props(mixed $props, Definition $definition, int $version, string $path): array
    {
        if (!Shape::isObject($props)) {
            $this->problem($path, 'invalid_structure', 'Must be an object with settings');

            return [];
        }

        $props    = $definition->migrate($props, $version);
        $complete = [];

        foreach (array_diff_key($props, $definition->settings) as $name => $_) {
            $this->problem(
                $path . '/' . strtr((string) $name, ['~' => '~0', '/' => '~1']),
                'unknown_setting',
                "$definition->type has no such setting; it has: " . implode(', ', array_keys($definition->settings))
            );
        }

        foreach ($definition->settings as $name => $setting) {
            $value    = array_key_exists($name, $props) ? $props[$name] : $setting->default;
            $problems = $setting->problems($value);

            foreach ($problems as [$below, $message]) {
                $this->problem("$path/$name$below", 'invalid_value', "$setting->title $message");
            }

            if ($problems === []) {
                $complete[$name] = $setting->normalise($value);
            }
        }

        return $complete;
    }

    /**
     * @param string[] $expected
     */
    private function keys(mixed $data, array $expected, string $path): bool
    {
        if (!Shape::isObject($data)) {
            $this->problem($path, 'invalid_structure', 'Must be an object');

            return false;
        }

        $keys    = array_map('strval', array_keys($data));
        $missing = array_diff($expected, $keys);
        $unknown = array_diff($keys, $expected);

        if ($missing !== []) {
            $this->problem($path, 'missing_key', 'Missing: ' . implode(', ', $missing));
        }

        if ($unknown !== []) {
            $this->problem($path, 'unknown_key', 'Only these keys are allowed: ' . implode(', ', $expected));
        }

        return $missing === [] && $unknown === [];
    }

    private function problem(string $path, string $code, string $message): void
    {
        $this->problems[] = new Problem($path, $code, $message);

        if (count($this->problems) >= self::MAX_PROBLEMS) {
            throw new InvalidPage($this->problems);
        }
    }
}
