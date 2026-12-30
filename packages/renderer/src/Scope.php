<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

use Sitefactory\SFPageBuilder\Elements\Setting\Setting;

/**
 * What a template can use at one place: the settings of the element, and inside a loop also those of the entry.
 */
final class Scope
{
    /**
     * @param array<string, Setting> $settings
     * @param array<string, mixed>   $props
     * @param string                 $elementId The id of the element.
     * @param string                 $loop      The positions in the loops around, such as "-0-2".
     * @param StyleClasses|null      $styles    Null if the element has no styles.
     * @param int                    $position  The position in the innermost loop, from 0.
     * @param Place                  $place     Where the element is.
     */
    public function __construct(
        public readonly array $settings,
        public readonly array $props,
        private readonly string $elementId,
        private readonly string $loop = '',
        public readonly ?StyleClasses $styles = null,
        public readonly int $position = 0,
        public readonly Place $place = new Place()
    ) {
    }

    /**
     * @param array<string, Setting> $settings
     * @param array<string, mixed>   $props
     */
    public function inside(array $settings, array $props, int $position): self
    {
        return new self(
            $settings + $this->settings,
            $props + $this->props,
            $this->elementId,
            "$this->loop-$position",
            position: $position,
            place: $this->place
        );
    }

    /**
     * An id that is unique on the page, because the one of the element is.
     */
    public function id(string $name): string
    {
        return self::idOf($this->elementId, $name) . $this->loop;
    }

    /**
     * An id in the HTML of another element. It cannot be in a loop there.
     */
    public static function idOf(string $elementId, string $name): string
    {
        return "sfpb-$elementId-$name";
    }
}
