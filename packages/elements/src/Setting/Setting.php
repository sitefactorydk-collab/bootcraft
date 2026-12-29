<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements\Setting;

use Sitefactory\SFPageBuilder\Elements\Breakpoint;
use Sitefactory\SFPageBuilder\Elements\InvalidDefinition;
use Sitefactory\SFPageBuilder\Elements\Shape;

/**
 * One setting of an element, as described in its definition.
 */
final class Setting
{
    public const NAME = '/^[a-z][A-Za-z0-9]{0,39}$/D';

    private const COMMON = ['type', 'title', 'description', 'default'];

    private const OPTIONAL = ['responsive', 'control', 'example'];

    /**
     * @param array<string, mixed> $limits What the kind of setting needs besides: maxLength, min and max, or options.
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
        public readonly mixed $example
    ) {
    }

    public static function fromArray(string $name, mixed $data, string $where): self
    {
        if (!preg_match(self::NAME, $name)) {
            throw new InvalidDefinition("$where: the name must be camelCase with at most 40 letters and digits");
        }

        $kind = is_array($data) ? $data['type'] ?? null : null;
        $keys = match ($kind) {
            'text', 'richText' => ['maxLength'],
            'integer'          => ['min', 'max'],
            'choice'           => ['options'],
            'boolean', 'link'  => [],
            default            => throw new InvalidDefinition(
                "$where: \"type\" must be text, richText, integer, boolean, choice or link"
            ),
        };

        $data = Shape::object($data, $where, array_merge(self::COMMON, $keys), self::OPTIONAL);

        foreach (array_diff($keys, ['options']) as $key) {
            if (!is_int($data[$key])) {
                throw new InvalidDefinition("$where: \"$key\" must be a whole number");
            }
        }

        $type = match ($kind) {
            'text'     => new TextType($data['maxLength']),
            'richText' => new RichTextType($data['maxLength']),
            'integer'  => new IntegerType($data['min'], $data['max']),
            'boolean'  => new BooleanType(),
            'choice'   => new ChoiceType(self::options($data['options'], $where)),
            'link'     => new LinkType(),
        };

        $responsive = $data['responsive'] ?? false;
        $control    = $data['control'] ?? $type->controls()[0];

        if (!is_bool($responsive)) {
            throw new InvalidDefinition("$where: \"responsive\" must be true or false");
        }

        if (!in_array($control, $type->controls(), true)) {
            throw new InvalidDefinition("$where: \"control\" must be one of " . implode(', ', $type->controls()));
        }

        $setting = new self(
            $name,
            $kind,
            array_intersect_key($data, array_flip($keys)),
            Shape::text($data['title'], "$where: \"title\""),
            Shape::text($data['description'], "$where: \"description\""),
            $type,
            $responsive,
            $control,
            $data['default'],
            $data['example'] ?? null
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
