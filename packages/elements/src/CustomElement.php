<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use JsonException;
use stdClass;

/**
 * An element that was made on the website, by an AI assistant or from an imported file: a definition, CSS, and
 * JavaScript if the user may use it. It never contains PHP.
 *
 * It uses the same definitions as add-ons, but with stricter rules, because nobody has programmed or installed it. An
 * object of this class has passed all of them.
 */
final class CustomElement
{
    /** All of these elements have it, and add-ons cannot, so they never clash. */
    public const VENDOR = 'custom';

    /** What the "custom/" of a type is followed by. */
    public const NAME = '/^(?=.{1,60}$)[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D';

    private const FORMAT = 'sf-page-builder-element';

    private const FORMAT_VERSION = 1;

    private const MAX_DEFINITION = 100_000;

    private const MAX_SCRIPT = 50_000;

    /** Large enough for any real file, even if it is written with many spaces. */
    private const MAX_JSON = 1_000_000;

    private const DEPTH = 64;

    /** What the maker decides. Type, version and migrations follow from it. */
    public const DESIGN = ['title', 'description', 'group', 'children', 'groups', 'settings', 'template'];

    /**
     * Characters that people do not see, or that make text appear in another order. Somebody who checks an element
     * must see what it really contains.
     */
    private const INVISIBLE = '/[\x{00}-\x{08}\x{0B}\x{0C}\x{0E}-\x{1F}\x{7F}-\x{9F}\x{AD}\x{200B}\x{200E}\x{200F}'
        . '\x{2028}-\x{202E}\x{2060}-\x{206F}\x{FEFF}\x{FFF9}-\x{FFFB}\x{E0000}-\x{E007F}]/u';

    /**
     * @param stdClass $data The definition as it was written. Arrays do not tell {} from [].
     */
    private function __construct(
        public readonly Definition $definition,
        public readonly string $style,
        public readonly string $script,
        public readonly stdClass $data
    ) {
    }

    /**
     * Makes an element, or a new version of one.
     *
     * @param stdClass     $design Only the keys in DESIGN are used.
     * @param self|null    $base   What pages may be using now. The version is raised if the settings have changed.
     * @param array<mixed> $steps  Migration steps from there. They are ignored if the version stays the same.
     *
     * @throws InvalidDefinition
     */
    public static function make(
        string $name,
        stdClass $design,
        string $style,
        string $script,
        ?self $base = null,
        array $steps = []
    ): self {
        Shape::matching($name, self::NAME, 'name (small letters, digits and single hyphens, such as "price-table")');

        $data = (object) (['type' => self::VENDOR . "/$name", 'version' => 1] + array_merge(
            ['title' => null, 'description' => null, 'group' => Definition::GROUP_CONTENT, 'children' => []],
            array_intersect_key(get_object_vars($design), array_flip(self::DESIGN))
        ));

        if ($base === null) {
            return self::fromParts($data, $style, $script);
        }

        $data->version    = $base->definition->version;
        $data->migrations = $base->data->migrations ?? [];
        $element          = self::fromParts($data, $style, $script);

        if (self::stored($element->definition) !== self::stored($base->definition)) {
            $data->migrations = [...$data->migrations, (object) ['from' => $data->version, 'steps' => $steps]];
            $data->version++;
            $element = self::fromParts($data, $style, $script);
        }

        $element->checkFollows($base);

        return $element;
    }

    /**
     * Reads what toJson() has written, here or on another website.
     *
     * @throws InvalidDefinition
     */
    public static function fromJson(string $json): self
    {
        if (strlen($json) > self::MAX_JSON) {
            throw new InvalidDefinition('the file is too large');
        }

        try {
            $file = json_decode($json, false, self::DEPTH + 1, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidDefinition('this is not valid JSON: ' . $e->getMessage());
        }

        if (!$file instanceof stdClass || ($file->format ?? null) !== self::FORMAT) {
            throw new InvalidDefinition('this file does not hold an element');
        }

        if (($file->formatVersion ?? null) !== self::FORMAT_VERSION) {
            throw new InvalidDefinition('this file was made with a newer version of the page builder');
        }

        Shape::object(
            get_object_vars($file),
            'the file',
            ['format', 'formatVersion', 'definition', 'css', 'script']
        );

        if (!$file->definition instanceof stdClass || !is_string($file->css) || !is_string($file->script)) {
            throw new InvalidDefinition('the file is damaged');
        }

        return self::fromParts($file->definition, $file->css, $file->script);
    }

    /**
     * For the database and for export.
     */
    public function toJson(bool $isPretty = false): string
    {
        return json_encode([
            'format'        => self::FORMAT,
            'formatVersion' => self::FORMAT_VERSION,
            'definition'    => $this->data,
            'css'           => $this->style,
            'script'        => $this->script,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            | ($isPretty ? JSON_PRETTY_PRINT : 0));
    }

    /**
     * What the classes, data attributes and animations of the element must start with.
     */
    public static function prefix(string $type): string
    {
        return strtr($type, '/', '-');
    }

    /**
     * Checks that this can take the place of an element that pages use, without losing anything on them.
     *
     * @throws InvalidDefinition
     */
    public function checkFollows(self $before): void
    {
        [$new, $old] = [$this->definition, $before->definition];

        if ($new->type !== $old->type) {
            throw new InvalidDefinition("the type must stay $old->type");
        }

        if ($new->version < $old->version) {
            throw new InvalidDefinition(
                "version $new->version is older than version $old->version, which is in use"
            );
        }

        if ($new->group !== $old->group) {
            throw new InvalidDefinition("group must stay $old->group, because pages may use the element");
        }

        $missing = array_diff($old->children, $new->children);

        if ($missing !== []) {
            throw new InvalidDefinition('children must still allow ' . implode(', ', $missing)
                . ', because pages may have it inside this element');
        }

        if ($new->version === $old->version && self::stored($new) !== self::stored($old)) {
            throw new InvalidDefinition('the settings have changed, but the version is the same as that of the element'
                . ' in use');
        }

        $checked = null;

        foreach (Samples::of($old) as $props) {
            $props = $new->migrate($props, $old->version);

            // The first sample holds all defaults. After that, only one setting at a time is different.
            $this->checkMigrated(array_filter(
                $props,
                static fn (string $name): bool => $checked === null || ($checked[$name] ?? null) !== $props[$name],
                ARRAY_FILTER_USE_KEY
            ), $old->version);
            $checked ??= $props;
        }
    }

    /**
     * @param array<string, mixed> $props
     */
    private function checkMigrated(array $props, int $from): void
    {
        $problem = null;

        foreach ($props as $name => $value) {
            $setting = $this->definition->settings[$name] ?? null;
            $problem = $setting === null
                ? "the setting $name does not exist any more. Rename or remove it in a migration step"
                : (($found = $setting->problems($value)[0] ?? null) === null ? null : "$name$found[0] $found[1]");

            if ($problem !== null) {
                throw new InvalidDefinition("pages that were saved with version $from would lose this element:"
                    . " $problem. Add migration steps for it, or allow what was allowed before");
            }
        }
    }

    private static function fromParts(stdClass $data, string $style, string $script): self
    {
        try {
            $json  = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE, self::DEPTH);
            $array = json_decode($json, true, self::DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidDefinition('the definition cannot be read: ' . $e->getMessage());
        }

        if (strlen($json) > self::MAX_DEFINITION) {
            throw new InvalidDefinition('the definition must not be larger than ' . self::MAX_DEFINITION . ' bytes');
        }

        self::checkVisible($array, 'the definition');
        self::checkVisible($style, 'css');
        self::checkVisible($script, 'script');

        if (isset($array['assets'])) {
            throw new InvalidDefinition('assets are not possible here. Use css and script instead');
        }

        $definition = Definition::fromArray($array);

        if (!str_starts_with($definition->type, self::VENDOR . '/')) {
            throw new InvalidDefinition('type must start with ' . self::VENDOR . '/');
        }

        self::checkTemplate($definition->template, $array['settings'], false, $definition->type, $script !== '');
        StyleSheet::check($style, self::prefix($definition->type));
        self::checkScript($script);

        // A copy, so that nobody can change it from outside.
        return new self($definition, $style, $script, json_decode($json, false, self::DEPTH, JSON_THROW_ON_ERROR));
    }

    private static function checkVisible(mixed $value, string $where): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                self::checkVisible((string) $key, $where);
                self::checkVisible($item, $where);
            }

            return;
        }

        // The result is false for invalid UTF-8.
        if (is_string($value) && preg_match(self::INVISIBLE, $value) !== 0) {
            throw new InvalidDefinition("$where contains characters that people cannot see, which is not allowed");
        }
    }

    /**
     * What a template of an add-on may do, but not one that was made here.
     *
     * @param array<string, mixed> $node
     * @param array<string, mixed> $lists Settings whose lists can be repeated at this place.
     */
    private static function checkTemplate(
        array $node,
        array $lists,
        bool $isInLoop,
        string $type,
        bool $hasScript,
        string $where = 'template'
    ): void {
        $prefix = 'data-' . self::prefix($type);

        foreach (array_keys($node['attributes'] ?? []) as $name) {
            // Bootstrap, Joomla and templates start scripts because of such attributes.
            if (str_starts_with($name, 'data-') && !preg_match("/^$prefix(?:$|-)/D", $name)) {
                throw new InvalidDefinition("$where/attributes/$name: the name must start with $prefix");
            }
        }

        if (($node['tag'] ?? null) === 'input' && !$hasScript) {
            throw new InvalidDefinition("$where: input is only possible with a script, because it does nothing"
                . ' without one. To show and hide something, use details and summary');
        }

        if (isset($node['each'])) {
            // Otherwise, a few short lists could be multiplied until the website runs out of memory.
            if ($isInLoop && !isset($lists[$node['each']])) {
                throw new InvalidDefinition("$where/each: inside a loop, only a list of the entry can be repeated");
            }

            $lists    = $lists[$node['each']]['item']['settings'];
            $isInLoop = true;
        }

        foreach ($node['content'] ?? [] as $i => $child) {
            self::checkTemplate($child, $lists, $isInLoop, $type, $hasScript, "$where/content/$i");
        }
    }

    private static function checkScript(string $script): void
    {
        if (strlen($script) > self::MAX_SCRIPT) {
            throw new InvalidDefinition('script must not be larger than ' . self::MAX_SCRIPT . ' bytes');
        }

        // Browsers would end the script there, or read the rest in another way.
        if (preg_match('~<(?:/?script|!--)~i', $script)) {
            throw new InvalidDefinition('script must be JavaScript without script tags, and must not contain <script,'
                . ' </script or <!--');
        }
    }

    /**
     * Everything that decides which values can be on saved pages. If this changes, the element needs a new version.
     *
     * @return array<string, mixed>
     */
    private static function stored(Definition $definition): array
    {
        return Samples::storedSettings($definition->settings);
    }
}
