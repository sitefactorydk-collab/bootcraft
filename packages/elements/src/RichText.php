<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Cleans formatted text. The result is written again from scratch and holds only the tags and attributes
 * listed here, so nothing from the input reaches the page unseen.
 */
final class RichText
{
    /**
     * Tag => attributes it may have.
     */
    public const ALLOWED = [
        'p' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'ul' => [], 'ol' => ['start'], 'li' => [], 'blockquote' => [], 'pre' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'small' => [],
        'sub' => [], 'sup' => [], 'code' => [], 'br' => [],
        'a' => ['href', 'target', 'rel'],
    ];

    /**
     * Removed together with what is inside. Any other unknown tag is removed, but its text stays.
     */
    private const DROPPED = [
        'script', 'style', 'template', 'noscript', 'iframe', 'object', 'embed', 'applet', 'svg', 'math',
        'head', 'title', 'textarea', 'select', 'xmp', 'noembed', 'noframes', 'plaintext',
    ];

    /** @var array<string, true> */
    private array $removed = [];

    /**
     * @param null|callable(string): string $resolveUrl Turns a stored address into the public one.
     */
    private function __construct(private $resolveUrl)
    {
    }

    /**
     * @param null|callable(string): string $resolveUrl
     */
    public static function clean(string $html, ?callable $resolveUrl = null): string
    {
        return (new self($resolveUrl))->process($html);
    }

    /**
     * Lists what clean() would remove.
     *
     * @return string[]
     */
    public static function problems(string $html): array
    {
        $cleaner = new self(null);
        $cleaner->process($html);

        return array_keys($cleaner->removed);
    }

    public static function isEmpty(string $html): bool
    {
        $text = html_entity_decode(strip_tags(self::clean($html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/^[\s\x{00A0}]*$/u', $text) === 1;
    }

    private function process(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        // A stray </body> would make the parser drop everything after it. Repeated, because removing one tag can
        // join the parts of another.
        do {
            $html = preg_replace('~</?(?:html|body)\b[^>]*>?~i', '', $html, -1, $count) ?? '';

            if ($count > 0) {
                $this->removed['the tags <html> and <body> are not allowed'] = true;
            }
        } while ($count > 0);

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>'
            . '<body>' . $html . '</body></html>',
            LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);

        return $body === null ? '' : $this->children($body, false);
    }

    private function children(DOMNode $parent, bool $insideLink): string
    {
        $html = '';

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement) {
                $html .= $this->element($node, $insideLink);
            } elseif ($node instanceof DOMText) {
                $html .= self::escape($node->data);
            } else {
                $this->removed['comments and processing instructions are not allowed'] = true;
            }
        }

        return $html;
    }

    private function element(DOMElement $element, bool $insideLink): string
    {
        $tag = strtolower($element->nodeName);

        if (!isset(self::ALLOWED[$tag])) {
            $this->removed["the tag <$tag> is not allowed"] = true;

            return in_array($tag, self::DROPPED, true) ? '' : $this->children($element, $insideLink);
        }

        if ($tag === 'a' && $insideLink) {
            $this->removed['a link inside a link is not allowed'] = true;

            return $this->children($element, true);
        }

        $attributes = $this->attributes($element, $tag);

        if ($tag === 'br') {
            return '<br>';
        }

        return "<$tag$attributes>" . $this->children($element, $insideLink || $tag === 'a') . "</$tag>";
    }

    private function attributes(DOMElement $element, string $tag): string
    {
        $html = '';

        foreach ($element->attributes as $attribute) {
            $name  = strtolower($attribute->nodeName);
            $value = (string) $attribute->nodeValue;

            if (!in_array($name, self::ALLOWED[$tag], true)) {
                $this->removed["the attribute $name on <$tag> is not allowed"] = true;
                continue;
            }

            if ($name === 'rel') {
                // Decided below, so that a stored value cannot weaken it.
                continue;
            }

            if ($name === 'href') {
                $value = $this->address($value);

                if ($value === null) {
                    $this->removed['the address of a link is not allowed'] = true;
                    continue;
                }
            }

            if ($name === 'target') {
                if ($value !== '_blank') {
                    $this->removed['the only allowed target of a link is _blank'] = true;
                    continue;
                }

                $html .= ' target="_blank" rel="noopener"';
                continue;
            }

            if ($name === 'start' && !preg_match('/^-?\d{1,6}$/D', $value)) {
                $this->removed['the start of a list must be a whole number'] = true;
                continue;
            }

            $html .= " $name=\"" . self::escape($value) . '"';
        }

        return $html;
    }

    private function address(string $url): ?string
    {
        if (!SafeUrl::isSafe($url)) {
            return null;
        }

        $url = $this->resolveUrl === null ? $url : ($this->resolveUrl)($url);

        return SafeUrl::isSafe($url) ? $url : null;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
