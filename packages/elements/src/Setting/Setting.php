<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements\Setting;

use Sitefactory\Bootcraft\Elements\Breakpoint;
use Sitefactory\Bootcraft\Elements\Condition;
use Sitefactory\Bootcraft\Elements\InvalidDefinition;
use Sitefactory\Bootcraft\Elements\Shape;

/**
 * One setting of an element, as described in its definition.
 */
final class Setting
{
    public const NAME = '/^[a-z][A-Za-z0-9]{0,39}$/D';

    private const COMMON = ['type', 'title', 'description', 'default'];

    private const OPTIONAL = ['responsive', 'control', 'example', 'if'];

    /**
     * @param array<string, mixed>      $limits    What the kind of setting needs besides: maxLength, min and max,
     *                                             options, accept, or sameSite.
     * @param array<string, mixed>|null $condition The editor shows the setting only if this applies.
     * @param string|null               $group     The group in the settings panel.
     */
    private function __construct(
        public readonly string $name,
        public readonly string $kind,
        public readonly array $limits,
        public readonly string $title,
        public readonly string $description,
        public readonly SettingType $type,
        public readonly bool $responsive,
        public readonly string $control,
        public readonly mixed $default,
        public readonly mixed $example,
        public readonly ?array $condition,
        public readonly ?string $group
    ) {
    }

    /**
     * Reads the settings of an element, or of the entries of a list.
     *
     * @param string[] $groups Names of the groups that a setting can belong to.
     * @param int      $depth  How many lists are around these settings.
     *
     * @return array<string, self>
     */
    public static function allFromArray(mixed $data, string $where, array $groups = [], int $depth = 0): array
    {
        if (!Shape::isObject($data)) {
            throw new InvalidDefinition("$where must be an object");
        }

        $settings = [];

        foreach ($data as $name => $setting) {
            $settings[$name] = self::fromArray((string) $name, $setting, "$where/$name", $groups, $depth);
        }

        foreach ($settings as $name => $setting) {
            if ($setting->condition !== null) {
                Condition::check($setting->condition, array_diff_key($settings, [$name => 1]), "$where/$name/if");
            }
        }

        return $settings;
    }

    /**
     * @param string[] $groups
     */
    private static function fromArray(string $name, mixed $data, string $where, array $groups, int $depth): self
    {
        if (!preg_match(self::NAME, $name)) {
            throw new InvalidDefinition("$where: the name must be camelCase with at most 40 letters and digits");
        }

        $kind = is_array($data) ? $data['type'] ?? null : null;
        $keys = match ($kind) {
            'text', 'richText', 'html' => ['maxLength'],
            'integer'          => ['min', 'max'],
            'choice'           => ['options'],
            'list'             => ['item', 'maxItems'],
            'file'             => ['accept'],
            'boolean', 'link', 'color', 'image', 'embed', 'icon', 'field', 'menu' => [],
            default            => throw new InvalidDefinition(
                "$where: \"type\" must be text, richText, integer, boolean, choice, link, color, image, file, embed,"
                . ' icon or list'
            ),
        };

        if ($kind === 'html' && $depth > 0) {
            throw new InvalidDefinition("$where: a list cannot hold raw HTML");
        }

        if ($kind === 'menu' && $depth > 0) {
            throw new InvalidDefinition("$where: a list cannot hold menus");
        }

        if ($kind === 'field' && $depth > 0) {
            throw new InvalidDefinition("$where: a list cannot hold custom fields");
        }

        $optional = [
            ...self::OPTIONAL,
            ...($groups === [] ? [] : ['group']),
            ...($kind === 'image' ? ['sameSite'] : []),
        ];
        $data     = Shape::object($data, $where, array_merge(self::COMMON, $keys), $optional);

        foreach (array_diff($keys, ['options', 'item', 'accept']) as $key) {
            if (!is_int($data[$key])) {
                throw new InvalidDefinition("$where: \"$key\" must be a whole number");
            }
        }

        if ($kind === 'file' && !in_array($data['accept'], FileType::ACCEPT, true)) {
            throw new InvalidDefinition("$where: \"accept\" must be one of " . implode(', ', FileType::ACCEPT));
        }

        if (!is_bool($data['sameSite'] ?? false)) {
            throw new InvalidDefinition("$where: \"sameSite\" must be true or false");
        }

        $type = match ($kind) {
            'text'     => new TextType($data['maxLength']),
            'richText' => new RichTextType($data['maxLength']),
            'html'     => new HtmlType($data['maxLength']),
            'integer'  => new IntegerType($data['min'], $data['max']),
            'boolean'  => new BooleanType(),
            'choice'   => new ChoiceType(self::options($data['options'], $where)),
            'link'     => new LinkType(),
            'color'    => new ColorType(),
            'image'    => new ImageType($data['sameSite'] ?? false),
            'file'     => new FileType($data['accept']),
            'embed'    => new EmbedType(),
            'icon'     => new IconType(),
            'field'    => new FieldType(),
            'menu'     => new MenuType(),
            'list'     => self::listType($data, $where, $depth),
        };

        $responsive = $data['responsive'] ?? false;
        $control    = $data['control'] ?? $type->controls()[0];

        if (!is_bool($responsive)) {
            throw new InvalidDefinition("$where: \"responsive\" must be true or false");
        }

        if ($responsive && $type instanceof ListType) {
            throw new InvalidDefinition("$where: a list cannot be responsive, but the settings of its entries can");
        }

        if (isset($data['group']) && !in_array($data['group'], $groups, true)) {
            throw new InvalidDefinition("$where: \"group\" must be one of " . implode(', ', $groups));
        }

        if (!in_array($control, $type->controls(), true)) {
            throw new InvalidDefinition("$where: \"control\" must be one of " . implode(', ', $type->controls()));
        }

        if ($control === 'table' && !self::isTable($type)) {
            throw new InvalidDefinition("$where: the control \"table\" needs a list of rows with exactly one setting,"
                . ' which is a list of cells with exactly one setting, which is a text');
        }

        $setting = new self(
            $name,
            $kind,
            array_intersect_key($data, array_flip([...array_diff($keys, ['item']), 'sameSite'])),
            Shape::text($data['title'], "$where: \"title\""),
            Shape::text($data['description'], "$where: \"description\""),
            $type,
            $responsive,
            $control,
            $data['default'],
            $data['example'] ?? null,
            $data['if'] ?? null,
            $data['group'] ?? null
        );

        foreach (['default', 'example'] as $key) {
            foreach (array_key_exists($key, $data) ? $setting->problems($data[$key]) : [] as [$path, $message]) {
                throw new InvalidDefinition("$where: \"$key\"$path $message");
            }
        }

        return $setting;
    }

    /**
     * @return list<array{string, string}> Path below the setting, and what is wrong there.
     */
    public function problems(mixed $value): array
    {
        if ($this->type instanceof ListType) {
            return $this->type->problemsBelow($value);
        }

        if (!$this->responsive) {
            return array_map(static fn (string $message): array => ['', $message], $this->type->problems($value));
        }

        if (!is_array($value) || !array_key_exists(Breakpoint::BASE, $value)) {
            return [['', 'must be an object with a value for "base" and, if needed, for larger screens']];
        }

        $problems = [];

        foreach ($value as $breakpoint => $single) {
            if (!in_array($breakpoint, Breakpoint::ALL, true)) {
                $problems[] = ['', 'has a screen size that is not one of: ' . implode(', ', Breakpoint::ALL)];
                continue;
            }

            foreach ($this->type->problems($single) as $message) {
                $problems[] = ["/$breakpoint", $message];
            }
        }

        return $problems;
    }

    public function normalise(mixed $value): mixed
    {
        if (!$this->responsive) {
            return $this->type->normalise($value);
        }

        $ordered = [];

        foreach (Breakpoint::ALL as $breakpoint) {
            if (array_key_exists($breakpoint, $value)) {
                $ordered[$breakpoint] = $this->type->normalise($value[$breakpoint]);
            }
        }

        return $ordered;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSchema(): array
    {
        $schema = $this->type->jsonSchema();
        $hint   = isset($schema['description']) ? ' ' . $schema['description'] : '';
        unset($schema['description']);

        if ($this->condition !== null) {
            $hint .= ' ' . Condition::describe($this->condition);
        }

        if ($this->responsive) {
            $schema = [
                'type'                 => 'object',
                'properties'           => array_fill_keys(Breakpoint::ALL, $schema),
                'required'             => [Breakpoint::BASE],
                'additionalProperties' => false,
            ];
        }

        $schema = ['title' => $this->title, 'description' => $this->description . $hint] + $schema;
        $schema['default'] = $this->normalise($this->default);

        if ($this->example !== null) {
            $schema['examples'] = [$this->normalise($this->example)];
        }

        return $schema;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function listType(array $data, string $where, int $depth): ListType
    {
        if ($depth >= ListType::MAX_DEPTH) {
            throw new InvalidDefinition("$where: only " . ListType::MAX_DEPTH . ' lists can be inside each other');
        }

        if ($data['maxItems'] < 1 || $data['maxItems'] > ListType::MAX_ITEMS) {
            throw new InvalidDefinition("$where: \"maxItems\" must be from 1 to " . ListType::MAX_ITEMS);
        }

        $item     = Shape::object($data['item'], "$where/item", ['title', 'settings']);
        $settings = self::allFromArray($item['settings'], "$where/item/settings", [], $depth + 1);

        if ($settings === []) {
            throw new InvalidDefinition("$where/item/settings must not be empty");
        }

        return new ListType(Shape::text($item['title'], "$where/item/title"), $settings, $data['maxItems']);
    }

    private static function isTable(SettingType $type): bool
    {
        $only = static fn (SettingType $list): ?self => $list instanceof ListType && count($list->settings) === 1
            ? array_values($list->settings)[0]
            : null;
        $cells = $only($type);
        $text  = $cells === null ? null : $only($cells->type);

        return $text !== null && $text->type instanceof TextType && !$text->responsive;
    }

    /**
     * @return array<int, array{value: int|string, title: string}>
     */
    private static function options(mixed $options, string $where): array
    {
        $seen = [];

        foreach (Shape::list($options, "$where: \"options\"") as $option) {
            $option = Shape::object($option, "$where: every option", ['value', 'title']);
            Shape::text($option['title'], "$where: the title of an option");

            if (!is_int($option['value']) && !is_string($option['value'])) {
                throw new InvalidDefinition("$where: the value of an option must be a text or a whole number");
            }

            // "1" and 1 would be the same key in a template map, so they may not both be used.
            $key = Shape::matching((string) $option['value'], '/^[A-Za-z0-9_-]{1,40}$/D', "$where: an option value");

            if (isset($seen["=$key"])) {
                throw new InvalidDefinition("$where: the option \"$key\" is listed twice");
            }

            $seen["=$key"] = true;
        }

        if ($seen === []) {
            throw new InvalidDefinition("$where: \"options\" must not be empty");
        }

        return $options;
    }
}
