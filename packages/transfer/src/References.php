<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Transfer;

use Sitefactory\Bootcraft\Elements\Node;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Elements\Setting\ColorType;
use Sitefactory\Bootcraft\Elements\Setting\FileType;
use Sitefactory\Bootcraft\Elements\Setting\FontType;
use Sitefactory\Bootcraft\Elements\Setting\HtmlType;
use Sitefactory\Bootcraft\Elements\Setting\ImageAddressType;
use Sitefactory\Bootcraft\Elements\Setting\ImageType;
use Sitefactory\Bootcraft\Elements\Setting\LinkType;
use Sitefactory\Bootcraft\Elements\Setting\ListType;
use Sitefactory\Bootcraft\Elements\Setting\RichTextType;
use Sitefactory\Bootcraft\Elements\Setting\Setting;
use Sitefactory\Bootcraft\Elements\Setting\SettingType;
use Sitefactory\Bootcraft\Elements\Styles;

/**
 * Finds everything on a page that exists outside of it, and can replace it: files, links, global colours and fonts.
 * It goes by the types of the settings, so it also works with the elements of add-ons.
 */
final class References
{
    /** An image, a video or another file that the page loads. */
    public const MEDIA = 'media';

    public const LINK = 'link';

    /** The id of a global colour, without "global:". An empty answer removes the colour. */
    public const COLOR = 'color';

    /** The same for a font. */
    public const FONT = 'font';

    /** Attributes of raw HTML with an address in quotes. */
    private const ATTRIBUTE = '/(?<=[\s"\'])(src|poster|href)(\s*=\s*)("[^"]*"|\'[^\']*\')/i';

    private const CSS_ADDRESS = '/\burl\(\s*(["\']?)([^"\'()\s]+)\1\s*\)/i';

    /** @var callable(string, string): string */
    private $change;

    /**
     * @param callable(string, string): string $change Gets one of the kinds above and a value, and returns the new one.
     */
    private function __construct(private readonly Registry $registry, callable $change)
    {
        $this->change = $change;
    }

    /**
     * @param callable(string, string): string $change Gets one of the kinds above and a value, and returns the new one.
     *
     * @return string The page as JSON. It has not been checked again.
     */
    public static function replace(Page $page, Registry $registry, callable $change): string
    {
        $self = new self($registry, $change);

        return (new Page(array_map($self->node(...), $page->root)))->toJson();
    }

    /**
     * @return array<string, string[]> Kind => every value once. All kinds are there.
     */
    public static function find(Page $page, Registry $registry): array
    {
        $found = [self::MEDIA => [], self::LINK => [], self::COLOR => [], self::FONT => []];

        self::replace($page, $registry, static function (string $kind, string $value) use (&$found): string {
            $found[$kind][$value] = $value;

            return $value;
        });

        return array_map(array_values(...), $found);
    }

    private function node(Node $node): Node
    {
        $definition = $node->unavailable === null ? $this->registry->get($node->type) : null;

        if ($definition === null) {
            return $node;
        }

        $props  = $node->props;
        $styles = $node->styles;

        foreach ($props as $name => $value) {
            $props[$name] = $this->setting($definition->settings[$name], $value);
        }

        foreach ($styles as $name => $values) {
            $type          = Styles::builtIn()->all[$name]->type;
            $styles[$name] = array_map(fn (mixed $value): mixed => $this->value($type, $value), $values);
        }

        return new Node(
            $node->id,
            $node->type,
            $node->version,
            $props,
            array_map($this->node(...), $node->children),
            styles: $styles
        );
    }

    private function setting(Setting $setting, mixed $value): mixed
    {
        return $setting->responsive
            ? array_map(fn (mixed $one): mixed => $this->value($setting->type, $one), $value)
            : $this->value($setting->type, $value);
    }

    private function value(SettingType $type, mixed $value): mixed
    {
        return match (true) {
            $type instanceof ListType         => array_map(
                fn (array $item): array => $this->item($type, $item),
                $value
            ),
            $type instanceof ImageType,
            $type instanceof FileType         => ['src' => $this->address(self::MEDIA, $value['src'])] + $value,
            $type instanceof ImageAddressType => $this->address(self::MEDIA, $value),
            $type instanceof LinkType         => ['url' => $this->address(self::LINK, $value['url'])] + $value,
            $type instanceof ColorType        => $this->shared(self::COLOR, $value),
            $type instanceof FontType         => $this->shared(self::FONT, $value),
            $type instanceof RichTextType,
            $type instanceof HtmlType         => $this->html($value),
            default                           => $value,
        };
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     */
    private function item(ListType $type, array $item): array
    {
        foreach ($item as $name => $value) {
            $item[$name] = $this->setting($type->settings[$name], $value);
        }

        return $item;
    }

    private function address(string $kind, string $address): string
    {
        return $address === '' ? '' : ($this->change)($kind, $address);
    }

    private function shared(string $kind, string $value): string
    {
        if (!str_starts_with($value, ColorType::REFERENCE)) {
            return $value;
        }

        $id = ($this->change)($kind, substr($value, strlen(ColorType::REFERENCE)));

        return $id === '' ? '' : ColorType::REFERENCE . $id;
    }

    /**
     * Only what really changes is written again, so that everything else in the HTML stays as somebody has typed it.
     */
    private function html(string $html): string
    {
        $html = (string) preg_replace_callback(self::ATTRIBUTE, function (array $match): string {
            $address = html_entity_decode(substr($match[3], 1, -1), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $new     = $this->address(strtolower($match[1]) === 'href' ? self::LINK : self::MEDIA, $address);

            return $new === $address ? $match[0] : $match[1] . $match[2]
                . $match[3][0] . htmlspecialchars($new, ENT_QUOTES | ENT_HTML5, 'UTF-8') . $match[3][0];
        }, $html);

        return (string) preg_replace_callback(self::CSS_ADDRESS, function (array $match): string {
            $new = $this->address(self::MEDIA, $match[2]);

            return $new === $match[2] ? $match[0] : "url($match[1]$new$match[1])";
        }, $html);
    }
}
