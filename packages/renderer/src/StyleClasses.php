<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

use Sitefactory\SFPageBuilder\Elements\Definition;
use Sitefactory\SFPageBuilder\Elements\Node;
use Sitefactory\SFPageBuilder\Elements\Styles;

/**
 * The classes that connect an element with its styles. Most styles belong to one tag inside the element, which its
 * template can choose. A few, such as visibility, belong to the element as a whole.
 */
final class StyleClasses
{
    private function __construct(
        private readonly ?string $inner,
        private readonly ?string $outer,
        private readonly bool $hasInnerTag
    ) {
    }

    /**
     * @return self|null Null if the element has no styles.
     */
    public static function of(Definition $definition, Node $node): ?self
    {
        if ($node->styles === []) {
            return null;
        }

        $isOuter = array_map(
            static fn (string $name): bool => Styles::builtIn()->all[$name]->outer,
            array_keys($node->styles)
        );

        return new self(
            in_array(false, $isOuter, true) ? self::inner($node->id) : null,
            in_array(true, $isOuter, true) ? self::outer($node->id) : null,
            self::hasInnerTag($definition->template)
        );
    }

    public static function inner(string $id): string
    {
        return "sfpb-style-$id";
    }

    public static function outer(string $id): string
    {
        return "sfpb-outer-$id";
    }

    /**
     * @param bool $isMarked Whether the template has chosen this tag.
     *
     * @return string[]
     */
    public function for(bool $isMarked, bool $isOutermost): array
    {
        return array_values(array_filter([
            $isMarked || ($isOutermost && !$this->hasInnerTag) ? $this->inner : null,
            $isOutermost ? $this->outer : null,
        ]));
    }

    /**
     * @param array<string, mixed> $node
     */
    private static function hasInnerTag(array $node): bool
    {
        if (isset($node['styles'])) {
            return true;
        }

        foreach ($node['content'] ?? [] as $child) {
            if (self::hasInnerTag($child)) {
                return true;
            }
        }

        return false;
    }
}
