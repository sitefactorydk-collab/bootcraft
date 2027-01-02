<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements;

use Sitefactory\Bootcraft\Elements\Setting\BooleanType;
use Sitefactory\Bootcraft\Elements\Setting\ChoiceType;
use Sitefactory\Bootcraft\Elements\Setting\ColorType;
use Sitefactory\Bootcraft\Elements\Setting\EmbedType;
use Sitefactory\Bootcraft\Elements\Setting\FileType;
use Sitefactory\Bootcraft\Elements\Setting\HtmlType;
use Sitefactory\Bootcraft\Elements\Setting\IconType;
use Sitefactory\Bootcraft\Elements\Setting\ImageType;
use Sitefactory\Bootcraft\Elements\Setting\IntegerType;
use Sitefactory\Bootcraft\Elements\Setting\LinkType;
use Sitefactory\Bootcraft\Elements\Setting\ListType;
use Sitefactory\Bootcraft\Elements\Setting\RichTextType;
use Sitefactory\Bootcraft\Elements\Setting\Setting;
use Sitefactory\Bootcraft\Elements\Setting\TextType;

/**
 * The "if" of templates and settings: {"setting": "title"}, or with "is" or "isNot" and a value.
 * {"setting": "title", "empty": true} is the opposite of the first one. In a list of conditions, all must apply. In
 * {"any": [...]}, one of them is enough. In a loop, {"position": "first"} is true for the first entry, and
 * {"position": "later"} for all others. In an element with a label, {"current": true} is true for the one that is shown
 * first, and {"current": false} for the others next to it.
 */
final class Condition
{
    /** Kinds of settings that can be empty or off. */
    private const CAN_BE_EMPTY = [
        TextType::class, RichTextType::class, BooleanType::class, LinkType::class, ColorType::class, ListType::class,
        ImageType::class, FileType::class, EmbedType::class, HtmlType::class, IconType::class,
    ];

    private const POSITIONS = ['first', 'later'];

    private const CAN_BE_COMPARED = [ChoiceType::class, BooleanType::class, IntegerType::class];

    /**
     * @param array<string, Setting> $settings The settings that it may ask for.
     * @param bool                   $isInLoop Whether it may ask for the position in a loop.
     * @param bool                   $hasLabel Whether it may ask if the element is the current one.
     */
    public static function check(
        mixed $condition,
        array $settings,
        string $where,
        bool $isInLoop = false,
        bool $hasLabel = false
    ): void {
        if (is_array($condition) && $condition !== [] && array_is_list($condition)) {
            foreach ($condition as $i => $single) {
                self::checkSingle($single, $settings, "$where/$i", $isInLoop, $hasLabel);
            }

            return;
        }

        self::checkSingle($condition, $settings, $where, $isInLoop, $hasLabel);
    }

    /**
     * @param array<string, Setting> $settings
     */
    private static function checkSingle(
        mixed $condition,
        array $settings,
        string $where,
        bool $isInLoop,
        bool $hasLabel
    ): void {
        if (is_array($condition) && array_key_exists('any', $condition)) {
            $any = Shape::list(Shape::object($condition, $where, ['any'])['any'], "$where/any");

            if (count($any) < 2) {
                throw new InvalidDefinition("$where/any must have at least two conditions");
            }

            foreach ($any as $i => $single) {
                self::check($single, $settings, "$where/any/$i", $isInLoop, $hasLabel);
            }

            return;
        }

        if (is_array($condition) && array_key_exists('position', $condition)) {
            $position = Shape::object($condition, $where, ['position'])['position'];

            if (!$isInLoop || !in_array($position, self::POSITIONS, true)) {
                throw new InvalidDefinition("$where/position is only possible in a loop of a template, and must be"
                    . ' one of: ' . implode(', ', self::POSITIONS));
            }

            return;
        }

        if (is_array($condition) && array_key_exists('current', $condition)) {
            if (!$hasLabel || !is_bool(Shape::object($condition, $where, ['current'])['current'])) {
                throw new InvalidDefinition("$where/current is only possible in an element with a label, and must be"
                    . ' true or false');
            }

            return;
        }

        $condition  = Shape::object($condition, $where, ['setting'], ['is', 'isNot', 'empty']);
        $asksEmpty = array_key_exists('empty', $condition);

        if ($asksEmpty && ($condition['empty'] !== true || count($condition) !== 2)) {
            throw new InvalidDefinition("$where/empty must be true, and cannot stand next to is or isNot");
        }

        $setting    = self::setting(
            $condition['setting'],
            $settings,
            "$where/setting",
            count($condition) === 1 || $asksEmpty ? self::CAN_BE_EMPTY : self::CAN_BE_COMPARED
        );

        foreach (['is', 'isNot'] as $key) {
            if (array_key_exists($key, $condition) && $setting->type->problems($condition[$key]) !== []) {
                throw new InvalidDefinition("$where/$key is not a possible value of {$setting->name}");
            }
        }
    }

    /**
     * Finds the setting that a definition names, and checks that it can be used there.
     *
     * @param array<string, Setting> $settings
     * @param class-string[]         $types
     */
    public static function setting(
        mixed $name,
        array $settings,
        string $where,
        array $types,
        bool $mayBeResponsive = false
    ): Setting {
        $setting = is_string($name) ? $settings[$name] ?? null : null;

        if ($setting === null) {
            throw new InvalidDefinition("$where must be the name of a setting of this element");
        }

        if (!in_array($setting->type::class, $types, true)) {
            throw new InvalidDefinition("$where: the setting $name has a type that cannot be used here");
        }

        if ($setting->responsive && !$mayBeResponsive) {
            throw new InvalidDefinition(
                "$where: only classes and variables can use $name, because it has a value per screen size"
            );
        }

        return $setting;
    }

    /**
     * Explains it to AI assistants.
     *
     * @param array<mixed> $condition
     */
    public static function describe(array $condition): string
    {
        return 'Only used if ' . self::describeAll($condition) . '.';
    }

    /**
     * @param array<mixed> $condition
     *
     * @return list<array<string, mixed>>
     */
    public static function all(array $condition): array
    {
        return array_is_list($condition) ? $condition : [$condition];
    }

    /**
     * @param array<mixed> $condition
     */
    private static function describeAll(array $condition): string
    {
        return implode(' and ', array_map(self::describeSingle(...), self::all($condition)));
    }

    /**
     * @param array<string, mixed> $condition
     */
    private static function describeSingle(array $condition): string
    {
        if (isset($condition['any'])) {
            return '(' . implode(' or ', array_map(self::describeAll(...), $condition['any'])) . ')';
        }

        $parts = [];

        foreach (['is' => 'is', 'isNot' => 'is not'] as $key => $word) {
            if (array_key_exists($key, $condition)) {
                $parts[] = "$word " . json_encode($condition[$key], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }

        if (isset($condition['empty'])) {
            $parts[] = 'is off or empty';
        }

        return "\"{$condition['setting']}\" " . ($parts === [] ? 'is on or not empty' : implode(' and ', $parts));
    }
}
