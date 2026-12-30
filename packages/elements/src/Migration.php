<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use Sitefactory\SFPageBuilder\Elements\Setting\Setting;

/**
 * Changes the settings of a saved element from one version to the next. Migrations are data, so that elements
 * without PHP code can have them too.
 */
final class Migration
{
    private const STEPS = [
        'rename'     => ['setting', 'to'],
        'remove'     => ['setting'],
        'set'        => ['setting', 'value'],
        'map'        => ['setting', 'values'],
        'responsive' => ['setting'],
        'each'       => ['setting', 'steps'],
    ];

    /**
     * @param list<array<string, mixed>> $steps
     */
    private function __construct(private readonly array $steps)
    {
    }

    /**
     * @return array<int, self> Version it starts from => migration to the next version.
     */
    public static function listFromArray(mixed $data, int $currentVersion): array
    {
        $migrations = [];

        foreach (Shape::list($data, 'migrations') as $i => $entry) {
            $entry = Shape::object($entry, "migrations/$i", ['from', 'steps']);
            $steps = Shape::list($entry['steps'], "migrations/$i/steps");

            self::checkSteps($steps, "migrations/$i/steps");

            $migrations[] = [$entry['from'], new self($steps)];
        }

        $expected = $currentVersion > 1 ? range(1, $currentVersion - 1) : [];

        if (array_column($migrations, 0) !== $expected) {
            throw new InvalidDefinition(
                "migrations must hold one entry for each version before $currentVersion, starting from 1 and in order"
            );
        }

        return array_combine($expected, array_column($migrations, 1));
    }

    /**
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     */
    public function apply(array $props): array
    {
        foreach ($this->steps as $step) {
            $name = $step['setting'];

            if ($step['op'] === 'set') {
                // Only fills a gap: a value that somebody chose is never overwritten.
                $props += [$name => $step['value']];
                continue;
            }

            if (!array_key_exists($name, $props)) {
                continue;
            }

            $value = $props[$name];

            switch ($step['op']) {
                case 'rename':
                    unset($props[$name]);
                    $props[$step['to']] = $value;
                    break;
                case 'remove':
                    unset($props[$name]);
                    break;
                case 'map':
                    $props[$name] = is_array($value)
                        ? array_map(static fn (mixed $single): mixed => self::mapped($single, $step['values']), $value)
                        : self::mapped($value, $step['values']);
                    break;
                case 'responsive':
                    $props[$name] = [Breakpoint::BASE => $value];
                    break;
                case 'each':
                    $props[$name] = is_array($value)
                        ? array_map(static fn (mixed $item): mixed => self::applyToItem($step['steps'], $item), $value)
                        : $value;
                    break;
            }
        }

        return $props;
    }

    /**
     * @param list<array<string, mixed>> $steps
     */
    private static function applyToItem(array $steps, mixed $item): mixed
    {
        // PageReader refuses anything that is not an object, and says where.
        return Shape::isObject($item) ? (new self($steps))->apply($item) : $item;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    private static function mapped(mixed $value, array $values): mixed
    {
        $key = is_bool($value) ? ($value ? 'true' : 'false') : $value;

        return (is_string($key) || is_int($key)) && array_key_exists($key, $values) ? $values[$key] : $value;
    }

    private static function checkSteps(mixed $steps, string $where): void
    {
        foreach (Shape::list($steps, $where) as $i => $step) {
            self::checkStep($step, "$where/$i");
        }
    }

    private static function checkStep(mixed $step, string $where): void
    {
        $op = is_array($step) ? $step['op'] ?? null : null;

        if (!is_string($op) || !isset(self::STEPS[$op])) {
            throw new InvalidDefinition("$where: \"op\" must be one of: " . implode(', ', array_keys(self::STEPS)));
        }

        $step = Shape::object($step, $where, ['op', ...self::STEPS[$op]]);

        foreach (['setting', 'to'] as $key) {
            if (isset($step[$key])) {
                Shape::matching($step[$key], Setting::NAME, "$where/$key");
            }
        }

        if ($op === 'each') {
            self::checkSteps($step['steps'], "$where/steps");
        }

        if ($op === 'map' && (!is_array($step['values']) || $step['values'] === [])) {
            throw new InvalidDefinition("$where/values must be an object with old and new values");
        }
    }
}
