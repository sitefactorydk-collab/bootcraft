<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

use Sitefactory\SFPageBuilder\Elements\MediaUrl;
use Sitefactory\SFPageBuilder\Elements\RichText;
use Sitefactory\SFPageBuilder\Elements\SafeUrl;
use Sitefactory\SFPageBuilder\Elements\Setting\ColorType;

/**
 * What the PHP of an add-on may need to know about the element and the page around it.
 */
final class ElementContext
{
    /**
     * @param string $id The id of the element. It is unique on the page.
     */
    public function __construct(
        public readonly string $id,
        private readonly LinkResolver $links,
        private readonly PageIds $pageIds,
        private readonly MediaResolver $media = new PlainMedia()
    ) {
    }

    /**
     * An id for the HTML that no other element on the page has got from here. It gets a number if needed.
     */
    public function uniqueId(string $wanted): string
    {
        return $this->pageIds->claim($wanted);
    }

    /**
     * A formatted text as visitors get it: cleaned, and with readable addresses.
     */
    public function richText(string $html): string
    {
        return RichText::clean($html, $this->links->resolve(...));
    }

    /**
     * An address as visitors get it, not escaped. It is empty if the address is not safe.
     */
    public function url(string $url): string
    {
        $url = $url !== '' && SafeUrl::isSafe($url) ? $this->links->resolve($url) : '';

        return SafeUrl::isSafe($url) ? $url : '';
    }

    /**
     * The address of an image or file as visitors get it, not escaped: the "src" of the setting. It is empty if the
     * address is not safe.
     */
    public function mediaUrl(string $address): string
    {
        $address = $address !== '' && MediaUrl::isSafe($address) ? $this->media->resolveMedia($address) : '';

        return MediaUrl::isSafe($address) ? $address : '';
    }

    /**
     * A colour setting as CSS: it can also refer to a global colour of the website. Empty stays empty.
     */
    public function color(string $value): string
    {
        return ColorType::css($value);
    }
}
