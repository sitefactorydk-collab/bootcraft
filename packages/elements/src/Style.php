<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use Sitefactory\SFPageBuilder\Elements\Setting\ChoiceType;
use Sitefactory\SFPageBuilder\Elements\Setting\ColorType;
use Sitefactory\SFPageBuilder\Elements\Setting\FontType;
use Sitefactory\SFPageBuilder\Elements\Setting\ImageAddressType;
use Sitefactory\SFPageBuilder\Elements\Setting\IntegerType;
use Sitefactory\SFPageBuilder\Elements\Setting\SettingType;

/**
 * One thing about the look of an element, such as the space above it. Every element can have it, and every screen
 * size can have a value of its own. packages/elements/resources/styles.json describes all of them.
 */
final class Style
{
    /**
     * @param array<string, mixed>        $limits min and max, or options.
     * @param string|null                 $set    Styles that are shown together, such as the four sides.
     * @param string|array<string, string> $css   A declaration with {value}, or one for each choice.
     * @param array<string, int|string>   $needs  Values of other styles that this one does not work without.
     * @param bool                        $outer  It belongs to the outermost tag, and counts for each screen size
     *                                            on its own.
     */
    private function __construct(
        public readonly string $name,
        public readonly string $kind,
        public readonly SettingType $type,
        public readonly string $title,
        public readonly string $description,
        public readonly string $group,
        public readonly ?string $set,
        public readonly array $limits,
        public readonly string|array $css,
        public readonly array $needs,
        public readonly bool $outer
    ) {
    }

    /**
     * @param array<string, mixed> $data From our own file, so it is not checked in detail.
     */
    public static function fromArray(string $name, array $data): self
    {
        return new self(
            $name,
            $data['type'],
            match ($data['type']) {
                'integer' => new IntegerType($data['min'], $data['max']),
                'choice'  => new ChoiceType($data['options']),
                'color'   => new ColorType(),
                'font'    => new FontType(),
                'image'   => new ImageAddressType(),
            },
            $data['title'],
            $data['description'],
            $data['group'],
            $data['set'] ?? null,
            array_intersect_key($data, ['min' => 1, 'max' => 1, 'options' => 1]),
            $data['css'],
            $data['needs'] ?? [],
            $data['outer'] ?? false
        );
    }

    /**
     * @return list<array{string, string}> Path below the style, and what is wrong there.
     */
    public function problems(mixed $values): array
    {
        if (!Shape::isObject($values)) {
            return [['', 'must be an object with values for screen sizes, such as {"base": …, "md": …}']];
        }

        $problems = [];

        foreach ($values as $breakpoint => $value) {
            if (!in_array($breakpoint, Breakpoint::ALL, true)) {
                $problems[] = ['', 'has a screen size that is not one of: ' . implode(', ', Breakpoint::ALL)];
                continue;
            }

            foreach ($this->type->problems($value) as $message) {
                $problems[] = ["/$breakpoint", $message];
            }
        }

        return $problems;
    }

    /**
     * @param array<string, mixed> $values Checked values.
     *
     * @return array<string, mixed> In the order of the screen sizes, without empty ones.
     */
    public function normalise(array $values): array
    {
        $ordered = [];

        foreach (Breakpoint::ALL as $breakpoint) {
            if (isset($values[$breakpoint]) && $values[$breakpoint] !== '') {
                $ordered[$breakpoint] = $this->type->normalise($values[$breakpoint]);
            }
        }

        return $ordered;
    }

    /**
     * The declaration for one value, such as "padding-top:20px". It is empty if there is nothing to declare.
     *
     * @param null|callable(string): string $resolve Turns the stored address of an image into the one for visitors.
     */
    public function css(int|string $value, ?callable $resolve = null): string
    {
        // Whatever came past the checks must not be able to end this declaration and start something else.
        if ($this->type->problems($value) !== []) {
            return '';
        }

        if ($this->type instanceof ImageAddressType) {
            $address = $resolve === null || $value === '' ? (string) $value : $resolve((string) $value);

            return $address === '' || !MediaUrl::isSafe($address)
                ? ''
                : str_replace('{value}', MediaUrl::css($address), $this->css);
        }

        if (is_array($this->css)) {
            return $this->css[$value];
        }

        return str_replace('{value}', match (true) {
            $this->type instanceof ColorType => ColorType::css((string) $value),
            $this->type instanceof FontType  => FontType::css((string) $value),
            default                          => (string) $value,
        }, $this->css);
    }

    /**
     * The same for all screen sizes, for assistants. It is much shorter than jsonSchema().
     *
     * @return array<string, mixed>
     */
    public function valueSchema(): array
    {
        $value = $this->type->jsonSchema();
        $hint  = isset($value['description']) ? ' ' . $value['description'] : '';

        return ['description' => $this->description . $hint] + $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSchema(): array
    {
        $value = $this->type->jsonSchema();
        $hint  = isset($value['description']) ? ' ' . $value['description'] : '';
        unset($value['description']);

        return [
            'title'                => $this->title,
            'description'          => $this->description . $hint,
            'type'                 => 'object',
            'properties'           => array_fill_keys(Breakpoint::ALL, $value),
            'additionalProperties' => false,
        ];
    }
}
