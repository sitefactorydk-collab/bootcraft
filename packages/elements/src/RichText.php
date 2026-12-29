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
    public const DROPPED = [
        'script', 'style', 'template', 'noscript', 'iframe', 'object', 'embed', 'applet', 'svg', 'math',
        'head', 'title', 'textarea', 'select', 'xmp', 'noembed', 'noframes', 'plaintext',
    ];

    /**
     * Tags that hold a line of text: no other block, and no list, can be inside. The rest of the allowed tags, apart
     * from lists, their entries and quotes, belong to the text itself.
     */
    public const BLOCKS = ['p', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre'];

    /**
     * Not allowed either, but the text in them stands on its own. It becomes a paragraph, so that it does not run
     * into the text next to it.
     */
    public const PARAGRAPHS = [
        'div', 'h1', 'section', 'article', 'header', 'footer', 'main', 'aside', 'nav', 'address', 'figure',
        'figcaption', 'dt', 'dd', 'td', 'th',
    ];

    private const CONTAINERS = ['blockquote', 'ul', 'ol', 'li'];

    /** The parser gives up at 256 levels and loses the rest of the text, so this has to stay well below. */
    private const MAX_DEPTH = 100;

    private const WHITESPACE = '/^[ \t\n\r\f]*$/D';

    /** @var array<string, true> */
    private array $removed = [];

    private string $html = '';

    /**
     * The tags around the current place, up to the nearest list entry, quote or the text as a whole. Each is only
     * written when there is something to put into it, and "used" tells whether that has happened.
     *
     * @var list<array{tag: string, start: string, isBlock: bool, isOpen: bool, used: bool}>
     */
    private array $around = [];

    /**
     * @param null|callable(string): string $resolveUrl Turns a stored address into the public one.
     */
    private function __construct(private $resolveUrl)
    {
    }

    /**
     * The result always has the same structure: a block is never inside another block or inside formatting such as
     * bold, and a list only has entries. Browsers and PHP repair other structures in different ways, so without this
     * the preview could differ from the public page. Cleaning the result again changes nothing.
     *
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
        // join the parts of another. Nobody writes that more than a few times by accident.
        for ($i = 0, $count = 1; $count > 0; $i++) {
            $html = preg_replace('~</?(?:html|body)\b[^>]*>?~i', '', $html, -1, $count) ?? '';

            if ($count > 0) {
                $this->removed['the tags <html> and <body> are not allowed'] = true;
            }

            if ($i > 9) {
                return '';
            }
        }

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

        if ($body !== null) {
            $this->children($body, 0);
        }

        return preg_match(self::WHITESPACE, $this->html) ? '' : $this->html;
    }

    private function children(DOMNode $parent, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            $this->removed['tags are nested more than ' . self::MAX_DEPTH . ' levels deep'] = true;

            return;
        }

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement) {
                $this->element($node, $depth + 1);
            } elseif ($node instanceof DOMText) {
                $this->text($node->data);
            } else {
                $this->removed['comments and processing instructions are not allowed'] = true;
            }
        }
    }

    private function element(DOMElement $element, int $depth): void
    {
        $tag = strtolower($element->nodeName);

        if (!isset(self::ALLOWED[$tag])) {
            $this->removed["the tag <$tag> is not allowed"] = true;

            if (in_array($tag, self::PARAGRAPHS, true)) {
                $this->block($element, 'p', '<p>', false, $depth);
            } elseif (!in_array($tag, self::DROPPED, true)) {
                $this->children($element, $depth);
            }

            return;
        }

        if ($tag === 'a' && in_array('a', array_column($this->around, 'tag'), true)) {
            $this->removed['a link inside a link is not allowed'] = true;
            $this->children($element, $depth);

            return;
        }

        $start = "<$tag{$this->attributes($element, $tag)}>";

        if ($tag === 'br') {
            $this->open();
            $this->html .= '<br>';
        } elseif ($tag === 'li') {
            // Only reached outside of a list.
            $this->block($element, 'p', '<p>', false, $depth);
        } elseif (in_array($tag, self::BLOCKS, true)) {
            $this->block($element, $tag, $start, true, $depth);
        } elseif (in_array($tag, self::CONTAINERS, true)) {
            $this->container($element, $tag, $start, $depth);
        } elseif (in_array($tag, array_column($this->around, 'tag'), true)) {
            // Bold inside bold means nothing. Many of them, written again in each block, would keep the server busy.
            $this->children($element, $depth);
        } else {
            $this->around[] = self::tag($tag, $start, false);
            $this->children($element, $depth);
            $this->end(array_pop($this->around));
        }
    }

    /**
     * @param bool $keepEmpty Whether to write the block if there is nothing in it.
     */
    private function block(DOMElement $element, string $tag, string $start, bool $keepEmpty, int $depth): void
    {
        $outside = $this->interrupt();
        array_unshift($this->around, self::tag($tag, $start, true));
        $this->children($element, $depth);

        $block = $this->around[0];
        array_map($this->end(...), array_reverse($this->around));

        if ($keepEmpty && !$block['used']) {
            $this->html .= "$start</$tag>";
        }

        $this->around = $outside;
    }

    /**
     * A quote or a list. Formatting around it goes into the lines of text inside.
     */
    private function container(DOMElement $element, string $tag, string $start, int $depth): void
    {
        $outside     = $this->interrupt();
        $before      = strlen($this->html);
        $this->html .= $start;

        if ($tag === 'blockquote') {
            $this->children($element, $depth);
            array_map($this->end(...), array_reverse($this->around));
        } else {
            $this->entries($element, $depth);
        }

        $isEmpty      = preg_match(self::WHITESPACE, substr($this->html, $before + strlen($start))) === 1;
        $this->html   = $isEmpty ? substr($this->html, 0, $before) : "$this->html</$tag>";
        $this->around = $outside;
    }

    private function entries(DOMElement $list, int $depth): void
    {
        $formatting = $this->around;

        foreach ($list->childNodes as $node) {
            if ($node instanceof DOMText && preg_match(self::WHITESPACE, $node->data)) {
                $this->html .= str_replace("\r", "\n", $node->data);
                continue;
            }

            if ($node instanceof DOMElement && $node->nodeName === 'li') {
                $this->attributes($node, 'li');
                $this->html .= '<li>';
                $this->children($node, $depth + 1);
            } elseif ($node instanceof DOMElement || $node instanceof DOMText) {
                $this->html .= '<li>';
                $node instanceof DOMElement ? $this->element($node, $depth + 1) : $this->text($node->data);
            } else {
                $this->removed['comments and processing instructions are not allowed'] = true;
                continue;
            }

            array_map($this->end(...), array_reverse($this->around));
            $this->html  .= '</li>';
            $this->around = $formatting;
        }
    }

    private function text(string $text): void
    {
        // Browsers read every kind of line break as this one.
        $text     = str_replace("\r", "\n", $text);
        $isClosed = array_filter($this->around, static fn (array $tag): bool => !$tag['isOpen']) !== [];
        $isCode   = ($this->around[0]['tag'] ?? '') === 'pre';

        if ($isCode && !$this->around[0]['isOpen']) {
            // Browsers ignore a line break at the start.
            $text = ltrim($text, "\n");

            if ($text === '') {
                return;
            }
        } elseif ($isClosed && !$isCode && preg_match(self::WHITESPACE, $text)) {
            // Space alone needs no formatting, and at the start of a block it is not visible.
            $isInBlock   = $this->around[0]['isBlock'] && !$this->around[0]['isOpen'];
            $this->html .= $isInBlock ? '' : $text;

            return;
        }

        $this->open();
        $this->html .= self::escape($text);
    }

    private function open(): void
    {
        foreach ($this->around as &$tag) {
            $this->html   .= $tag['isOpen'] ? '' : $tag['start'];
            $tag['isOpen'] = $tag['used'] = true;
        }
    }

    /**
     * @param array{tag: string, isOpen: bool, ...} $tag
     */
    private function end(array $tag): void
    {
        $this->html .= $tag['isOpen'] ? "</$tag[tag]>" : '';
    }

    /**
     * Closes everything in front of a block, and leaves only the formatting to continue inside of it.
     *
     * @return list<array{tag: string, start: string, isBlock: bool, isOpen: bool, used: bool}> What goes on after it.
     */
    private function interrupt(): array
    {
        array_map($this->end(...), array_reverse($this->around));

        $outside = array_map(
            static fn (array $tag): array => ['isOpen' => false, 'used' => true] + $tag,
            $this->around
        );
        $this->around = array_values(array_filter($outside, static fn (array $tag): bool => !$tag['isBlock']));

        return $outside;
    }

    /**
     * @return array{tag: string, start: string, isBlock: bool, isOpen: bool, used: bool}
     */
    private static function tag(string $tag, string $start, bool $isBlock): array
    {
        return ['tag' => $tag, 'start' => $start, 'isBlock' => $isBlock, 'isOpen' => false, 'used' => false];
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
