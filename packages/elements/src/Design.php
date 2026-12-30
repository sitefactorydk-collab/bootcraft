<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use JsonException;
use Sitefactory\SFPageBuilder\Elements\Setting\ColorType;
use Sitefactory\SFPageBuilder\Elements\Setting\FontType;
use Sitefactory\SFPageBuilder\Elements\Setting\Setting;

/**
 * The global colours and fonts of a website. Pages store only their ids, so a change here reaches every page at once.
 * packages/elements/resources/design.json describes what one entry holds.
 */
final class Design
{
    /** What follows "global:". */
    private const ID = '/^[a-z0-9-]{1,40}$/D';

    /** Its text goes into CSS, in quotes. */
    private const FAMILY = '/^[\p{L}\p{N} _-]*$/uD';

    private const MAX_BYTES = 50_000;

    /** Fonts that visitors have already. */
    public const STACKS = [
        'sans'      => 'system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans","Liberation Sans",Arial,sans-serif',
        'serif'     => 'Georgia,"Noto Serif","Liberation Serif","Times New Roman",serif',
        'oldStyle'  => '"Iowan Old Style","Palatino Linotype",Palatino,"URW Palladio L",serif',
        'geometric' => 'Avenir,Montserrat,Corbel,"URW Gothic",sans-serif',
        'slab'      => 'Rockwell,"Rockwell Nova","Roboto Slab","DejaVu Serif",serif',
        'mono'      => 'ui-monospace,Menlo,Consolas,"Liberation Mono",monospace',
    ];

    /**
     * @param list<array{id: string, title: string, value: string}>                 $colors
     * @param list<array{id: string, title: string, stack: string, family: string}> $fonts
     */
    private function __construct(public readonly array $colors, public readonly array $fonts)
    {
    }

    public static function empty(): self
    {
        return new self([], []);
    }

    /**
     * @return array<string, Setting> The settings of colours and fonts, for the editor.
     */
    public static function settings(): array
    {
        $json = (string) file_get_contents(dirname(__DIR__) . '/resources/design.json');

        return Setting::allFromArray(json_decode($json, true, 64, JSON_THROW_ON_ERROR), 'design');
    }

    /**
     * @throws InvalidPage With everything that is wrong.
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = strlen($json) > self::MAX_BYTES ? null : json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $data = null;
        }

        if (!is_array($data) || array_diff_key($data, ['colors' => 1, 'fonts' => 1]) !== []) {
            throw new InvalidPage([new Problem('', 'invalid_structure', 'Must be an object with colors and fonts')]);
        }

        $problems = [];
        $found    = [];

        foreach (self::settings() as $name => $setting) {
            $entries = Shape::isList($data[$name] ?? []) ? $data[$name] ?? [] : [null];
            $ids     = [];
            $values  = [];

            foreach ($entries as $i => $entry) {
                $id = is_array($entry) ? $entry['id'] ?? null : null;

                if (!is_string($id) || !preg_match(self::ID, $id) || isset($ids["#$id"])) {
                    $problems[] = new Problem("/$name/$i/id", 'invalid_id', 'Must be an id that no other entry has');
                    continue;
                }

                $ids["#$id"] = true;
                $values[$i]  = array_diff_key($entry, ['id' => 1]);
                $problems    = [...$problems, ...self::problems($name, $values[$i], "/$name/$i")];
            }

            foreach ($setting->problems(array_values($values)) as [$path, $message]) {
                $problems[] = new Problem("/$name$path", 'invalid_value', "$setting->title $message");
            }

            if ($problems === []) {
                foreach ($setting->normalise(array_values($values)) as $i => $entry) {
                    $found[$name][] = ['id' => $entries[$i]['id']] + $entry;
                }
            }
        }

        if ($problems !== []) {
            throw new InvalidPage($problems);
        }

        return new self($found['colors'] ?? [], $found['fonts'] ?? []);
    }

    /**
     * What the settings alone do not know.
     *
     * @param array<string, mixed> $entry
     *
     * @return Problem[]
     */
    private static function problems(string $name, array $entry, string $path): array
    {
        $problems = [];

        if (trim((string) (is_string($entry['title'] ?? null) ? $entry['title'] : '')) === '') {
            $problems[] = new Problem("$path/title", 'invalid_value', 'Every entry needs a name');
        }

        $value = $entry['value'] ?? null;

        if ($name === 'colors' && (!is_string($value) || !str_starts_with($value, '#'))) {
            $problems[] = new Problem("$path/value", 'invalid_value', 'Must be a colour such as #0b6b61');
        }

        $family = $entry['family'] ?? '';

        if ($name === 'fonts' && (!is_string($family) || !preg_match(self::FAMILY, $family))) {
            $problems[] = new Problem(
                "$path/family",
                'invalid_value',
                'The name of a font can only have letters, digits, spaces, hyphens and underscores'
            );
        }

        return $problems;
    }

    /**
     * @return array{colors: list<array<string, string>>, fonts: list<array<string, string>>}
     */
    public function toArray(): array
    {
        return ['colors' => $this->colors, 'fonts' => $this->fonts];
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Changes with every change, so that nobody overwrites what somebody else has saved.
     */
    public function revision(): string
    {
        return md5($this->toJson());
    }

    /**
     * The colours and fonts as CSS variables. What pages refer to is only defined here.
     */
    public function css(): string
    {
        $css = '';

        foreach ($this->colors as $color) {
            $css .= ColorType::VARIABLE . "{$color['id']}:{$color['value']};";
        }

        foreach ($this->fonts as $font) {
            $family = trim($font['family']);
            $css   .= FontType::VARIABLE . $font['id'] . ':' . ($family === '' ? '' : "\"$family\",")
                . self::STACKS[$font['stack']] . ';';
        }

        return $css === '' ? '' : ":root{{$css}}";
    }
}
