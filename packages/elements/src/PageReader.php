<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use JsonException;
use Sitefactory\SFPageBuilder\Elements\Setting\ListType;
use Sitefactory\SFPageBuilder\Elements\Setting\RichTextType;
use Sitefactory\SFPageBuilder\Elements\Setting\Setting;
use stdClass;

/**
 * Turns page JSON into a checked page: it brings elements up to date, checks everything and fills in defaults.
 */
final class PageReader
{
    public const ID = '^[A-Za-z0-9_-]{1,64}$';

    private const NODE_KEYS = ['id', 'type', 'version', 'props', 'children'];

    /** The oldest page format that can still be read. */
    private const OLDEST = 1;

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

    private bool $mayUseHtml = false;

    /** The version of the page format that is being read. */
    private int $format = Page::SCHEMA_VERSION;

    private string $json = '';

    /** The same JSON, but with objects. Only read if it is needed. */
    private ?stdClass $objects = null;

    /**
     * The page as it was saved last: id => the element, and the type of the element around it.
     *
     * @var array<string, array{Node, ?string}>
     */
    private array $before = [];

    /** @var null|callable(string): string */
    private $filter = null;

    public function __construct(private readonly Registry $registry)
    {
    }

    /**
     * Reads a page that somebody wants to save. Anything unknown or invalid is refused.
     *
     * An element whose add-on is missing can only pass if $before holds exactly the same element in the same kind
     * of place. A page can therefore still be edited while an add-on is switched off, without losing its content
     * and without letting anything unchecked in.
     *
     * @param Page|null                      $before The saved version of the same page, from readStored().
     * @param null|callable(string): string $filter  The site's own filter for formatted text. It runs on texts
     *                                               that are new or changed, and the result is cleaned again.
     * @param bool                           $mayUseHtml Whether the user has the permission for raw HTML. Without it,
     *                                                   only elements with raw HTML that $before holds can pass, with
     *                                                   exactly the same settings.
     *
     * @throws InvalidPage
     */
    public function read(
        string $json,
        ?Page $before = null,
        ?callable $filter = null,
        bool $mayUseHtml = false
    ): Page {
        $this->mayUseHtml = $mayUseHtml;

        $page = $this->process($json, false, $before, $filter);

        // Filled in defaults make a page larger. It must still be readable after it is saved.
        if (strlen($page->toJson()) > self::MAX_BYTES) {
            throw new InvalidPage([self::tooLarge()]);
        }

        return $page;
    }

    /**
     * Reads a page that was saved before. The difference from read(): an element whose type is unknown or newer
     * than ours does not make the whole page unusable. It is kept as it is, but not shown. This happens when an
     * add-on is switched off, removed or replaced by an older version. The same is true if an add-on has changed
     * its element so that it does not fit what was saved, for example without a migration.
     *
     * @throws InvalidPage
     */
    public function readStored(string $json): Page
    {
        return $this->process($json, true, null, null);
    }

    private function process(string $json, bool $stored, ?Page $before, ?callable $filter): Page
    {
        $this->problems = [];
        $this->ids      = [];
        $this->elements = 0;
        $this->stored   = $stored;
        $this->filter   = $filter;
        $this->before   = [];
        $this->json     = $json;
        $this->objects  = null;

        $this->remember($before->root ?? [], null);

        $root = $this->nodes($this->decode($json), '/root', null, 1);

        if ($this->problems !== []) {
            throw new InvalidPage($this->problems);
        }

        return new Page($root);
    }

    /**
     * @param Node[] $nodes
     */
    private function remember(array $nodes, ?string $parent): void
    {
        foreach ($nodes as $node) {
            $this->before[$node->id] = [$node, $parent];
            $this->remember($node->children, $node->type);
        }
    }

    private static function tooLarge(): Problem
    {
        return new Problem('', 'too_large', 'The page is larger than 5 MB');
    }

    private function decode(string $json): mixed
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidPage([self::tooLarge()]);
        }

        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidPage([new Problem('', 'invalid_json', 'Not valid JSON: ' . $e->getMessage())]);
        }

        if (!$this->keys($data, ['schemaVersion', 'root'], '')) {
            throw new InvalidPage($this->problems);
        }

        $format = $data['schemaVersion'];

        if (!is_int($format) || $format < self::OLDEST || $format > Page::SCHEMA_VERSION) {
            throw new InvalidPage([new Problem(
                '/schemaVersion',
                'unsupported_schema_version',
                'Only versions ' . self::OLDEST . ' to ' . Page::SCHEMA_VERSION . ' of the page format are supported'
            )]);
        }

        // Version 1 has no styles. Apart from that, it is the same, so nothing has to be changed in it.
        $this->format = $format;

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
        if (!$this->keys($data, self::NODE_KEYS, $path, $this->format === 1 ? [] : ['styles'])) {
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
            return new Node($id, $type, $version, [], [], $this->original($path));
        }

        if (is_string($id) && $this->isUnchanged($id, $data, $parent)) {
            $this->claim($children, "$path/children", $depth + 1);

            return $this->before[$id][0];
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

        if ($this->stored && $versionIsValid && is_string($id) && self::isFromAddOn($definition)) {
            $checked = $this->propsOrProblem($data, $definition, $parent, $path);

            if ($checked instanceof Problem) {
                return new Node($id, $type, $version, [], [], $this->original($path), $checked);
            }
        }

        if ($parent === null ? !in_array($type, Page::ROOT, true) : !$parent->accepts($definition)) {
            $this->problem($path, 'not_allowed_here', $parent === null
                ? "$type cannot stand at the top level of a page; only " . implode(', ', Page::ROOT) . ' can'
                : "$parent->type cannot contain $type");
        }

        $checked ??= $versionIsValid && !$isNewer ? $this->props($props, $definition, $version, "$path/props") : [];

        if (!$this->stored && !$this->mayUseHtml && $definition->isRaw()) {
            $this->checkSameHtml($checked, $definition, is_string($id) ? $id : '', "$path/props");
        }

        if ($checked !== [] && $this->filter !== null && is_string($id)) {
            $checked = $this->filtered($checked, $definition, $this->before[$id][0] ?? null, "$path/props");
        }

        return new Node(
            is_string($id) ? $id : '',
            $type,
            $definition->version,
            $checked,
            $this->nodes($children, "$path/children", $definition, $depth + 1),
            styles: $this->styles($data['styles'] ?? [], $definition, "$path/styles")
        );
    }

    /**
     * Somebody without the permission works on a page with raw HTML from somebody else. The element may be moved, get
     * another look or be deleted, but not be changed. A copy has another id, so it does not pass either.
     *
     * @param array<string, mixed> $props
     */
    private function checkSameHtml(array $props, Definition $definition, string $id, string $path): void
    {
        $before = $this->before[$id][0] ?? null;

        if ($before?->type !== $definition->type || $before->unavailable !== null || $before->props !== $props) {
            $this->problem(
                $path,
                'html_not_allowed',
                "$definition->type can only be added, copied or changed with the permission for raw HTML. Without it,"
                    . ' the element can be moved or removed, and its settings must stay exactly as they are'
            );
        }
    }

    /**
     * Whether a saved element still fits what its add-on expects now.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>|Problem The checked settings, or the first thing that does not fit.
     */
    private function propsOrProblem(
        array $data,
        Definition $definition,
        ?Definition $parent,
        string $path
    ): array|Problem {
        if ($parent !== null && !$parent->accepts($definition)) {
            return new Problem($path, 'not_allowed_here', "$parent->type cannot contain $definition->type");
        }

        foreach (is_array($data['children']) ? $data['children'] : [] as $i => $child) {
            $type  = is_array($child) ? $child['type'] ?? null : null;
            $inner = is_string($type) ? $this->registry->get($type) : null;

            if ($inner !== null && !$definition->accepts($inner)) {
                $message = "$definition->type cannot contain $type";

                return new Problem("$path/children/$i", 'not_allowed_here', $message);
            }
        }

        [$others, $this->problems] = [$this->problems, []];

        try {
            $props = $this->props($data['props'], $definition, $data['version'], "$path/props");
        } catch (InvalidPage) {
            // There are too many to list. The first one is enough.
            $props = [];
        }

        [$found, $this->problems] = [$this->problems, $others];

        return $found[0] ?? $props;
    }

    private static function isFromAddOn(Definition $definition): bool
    {
        return str_contains($definition->type, '/');
    }

    /**
     * An element exactly as it is in the JSON. Arrays do not tell {} from [], so they would change what an add-on has
     * saved.
     */
    private function original(string $path): stdClass
    {
        $this->objects ??= json_decode($this->json, false, 64, JSON_THROW_ON_ERROR);
        $found = $this->objects;

        foreach (explode('/', substr($path, 1)) as $key) {
            $found = is_array($found) ? $found[(int) $key] : $found->$key;
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function isUnchanged(string $id, array $data, ?Definition $parent): bool
    {
        [$node, $parentType] = $this->before[$id] ?? [null, null];

        if ($node?->unavailable === null || $parentType !== $parent?->type) {
            return false;
        }

        $before = json_decode((string) json_encode($node->unavailable), true, 64, JSON_THROW_ON_ERROR);

        return self::sorted($before) === self::sorted($data);
    }

    /**
     * Applies the limits of the page to what is inside an element that cannot be used now. Otherwise, the page
     * could become invalid as soon as the add-on is back.
     */
    private function claim(mixed $children, string $path, int $depth): void
    {
        if (!is_array($children) || $children === []) {
            return;
        }

        if ($depth > self::MAX_DEPTH) {
            $this->problem($path, 'too_deep', 'Elements are nested more than ' . self::MAX_DEPTH . ' levels deep');

            return;
        }

        foreach ($children as $i => $child) {
            $id = $child['id'] ?? null;

            if (++$this->elements > self::MAX_ELEMENTS) {
                $this->problem($path, 'too_many_elements', 'More than ' . self::MAX_ELEMENTS . ' elements');
                throw new InvalidPage($this->problems);
            }

            if (is_string($id) && isset($this->ids[$id])) {
                $this->problem("$path/$i/id", 'duplicate_id', "The id $id is used more than once");
            } elseif (is_string($id)) {
                $this->ids[$id] = true;
            }

            $this->claim($child['children'] ?? null, "$path/$i/children", $depth + 1);
        }
    }

    /**
     * JSON objects have no fixed order, so the order of keys must not count as a change.
     */
    private static function sorted(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }

    /**
     * Applies the site's own filter to formatted texts. A text that was saved like this before is left alone, so
     * that someone with fewer rights can work on a page without damaging what others wrote.
     *
     * @param array<string, mixed> $props Checked settings.
     *
     * @return array<string, mixed>
     */
    private function filtered(array $props, Definition $definition, ?Node $before, string $path): array
    {
        $before = $before?->type === $definition->type ? $before->props : [];

        foreach ($props as $name => $value) {
            $setting = $definition->settings[$name];
            $known   = array_key_exists($name, $before) ? self::texts($setting, $before[$name]) : [];
            $value   = $this->filteredValue($setting, $value, $known);

            if ($value === $props[$name]) {
                continue;
            }

            foreach ($setting->problems($value) as [$below, $message]) {
                $this->problem("$path/$name$below", 'invalid_value', "$setting->title $message");
            }

            $props[$name] = $value;
        }

        return $props;
    }

    /**
     * @param string[] $known Texts that were in this setting before. In a list, they may have moved.
     */
    private function filteredValue(Setting $setting, mixed $value, array $known): mixed
    {
        if ($setting->type instanceof ListType) {
            foreach ($value as $i => $item) {
                foreach ($setting->type->settings as $name => $inner) {
                    $value[$i][$name] = $this->filteredValue($inner, $item[$name], $known);
                }
            }

            return $value;
        }

        if (!$setting->type instanceof RichTextType) {
            return $value;
        }

        $apply = fn (string $text): string => $text === '' || in_array($text, $known, true)
            ? $text
            : RichText::clean(($this->filter)($text));

        return $setting->responsive ? array_map($apply, $value) : $apply($value);
    }

    /**
     * @return string[] Every formatted text in a checked value.
     */
    private static function texts(Setting $setting, mixed $value): array
    {
        if ($setting->type instanceof RichTextType) {
            return array_values((array) $value);
        }

        $texts = [];

        foreach ($setting->type instanceof ListType ? $value : [] as $item) {
            foreach ($setting->type->settings as $name => $inner) {
                array_push($texts, ...self::texts($inner, $item[$name]));
            }
        }

        return $texts;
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
     * @return array<string, array<string, mixed>>
     */
    private function styles(mixed $data, Definition $definition, string $path): array
    {
        if (!Shape::isObject($data)) {
            $this->problem($path, 'invalid_structure', 'Must be an object with styles');

            return [];
        }

        $styles = Styles::builtIn();
        $valid  = [];

        foreach ($data as $name => $values) {
            $style = $styles->all[$name] ?? null;
            $below = $path . '/' . strtr((string) $name, ['~' => '~0', '/' => '~1']);

            if ($style !== null && !in_array($name, $definition->looks, true) && $this->stored) {
                // An add-on may allow less than before. The page must not become unusable because of that.
                continue;
            }

            if ($style === null || !in_array($name, $definition->looks, true)) {
                $this->problem(
                    $below,
                    'unknown_setting',
                    "$definition->type has no such style; it has: " . implode(', ', $definition->looks)
                );

                continue;
            }

            $problems = $style->problems($values);
            // "Top" alone would not say what is meant.
            $title    = ($style->set === null ? '' : "{$styles->sets[$style->set]['title']}: ") . $style->title;

            foreach ($problems as [$end, $message]) {
                $this->problem("$below$end", 'invalid_value', "$title $message");
            }

            if ($problems === []) {
                $valid[$name] = $values;
            }
        }

        return $styles->normalise($valid);
    }

    /**
     * @param string[] $expected
     * @param string[] $optional
     */
    private function keys(mixed $data, array $expected, string $path, array $optional = []): bool
    {
        if (!Shape::isObject($data)) {
            $this->problem($path, 'invalid_structure', 'Must be an object');

            return false;
        }

        $keys    = array_map('strval', array_keys($data));
        $missing = array_diff($expected, $keys);
        $unknown = array_diff($keys, $expected, $optional);

        if ($missing !== []) {
            $this->problem($path, 'missing_key', 'Missing: ' . implode(', ', $missing));
        }

        if ($unknown !== []) {
            $this->problem($path, 'unknown_key', 'Only these keys are allowed: '
                . implode(', ', [...$expected, ...$optional]));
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
