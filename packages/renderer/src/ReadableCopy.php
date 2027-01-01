<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

use DOMElement;
use DOMNode;
use DOMText;
use Sitefactory\Bootcraft\Elements\HtmlReader;
use Sitefactory\Bootcraft\Elements\MediaUrl;
use Sitefactory\Bootcraft\Elements\SafeUrl;

/**
 * The texts, images and links of a rendered page as simple HTML. A CMS stores it where it keeps normal texts, so that
 * its lists, search and feeds work, and the text can still be read without us.
 *
 * It is made from the HTML that visitors would get, so it works with every element, also those of add-ons. Everything
 * needs to be visible without CSS and JavaScript: what is closed or hidden at first, such as an accordion or a modal,
 * is open here. The result is written from scratch and holds only what is listed in this class.
 */
final class ReadableCopy
{
    private const INLINE = [
        'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'data', 'del', 'em', 'font', 'i', 'img', 'ins', 'kbd',
        'label', 'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr',
    ];

    /** Inline tags that are written. Of all others, only the text stays. */
    private const FORMATTING = [
        'abbr' => 'abbr', 'b' => 'strong', 'cite' => 'cite', 'code' => 'code', 'del' => 'del', 'em' => 'em',
        'i' => 'em', 'ins' => 'ins', 'kbd' => 'kbd', 'mark' => 'mark', 'q' => 'q', 's' => 's', 'small' => 'small',
        'strong' => 'strong', 'sub' => 'sub', 'sup' => 'sup', 'u' => 'u',
    ];

    /** Nothing in these can be read, or it means nothing without a script. */
    private const DROPPED = [
        'applet', 'audio', 'button', 'canvas', 'datalist', 'embed', 'form', 'head', 'iframe', 'input', 'link', 'map',
        'math', 'meta', 'noembed', 'noframes', 'noscript', 'object', 'option', 'param', 'plaintext', 'script',
        'select', 'source', 'style', 'svg', 'template', 'textarea', 'title', 'track', 'xmp',
    ];

    private const HEADINGS = ['h1' => 'h2', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h4', 'h5' => 'h5', 'h6' => 'h6'];

    /** A number or a label of a few words is not the paragraph that says what the page is about. */
    private const WORDS = 4;

    /** In the fingerprint, these make no difference. Text editors add and remove them. */
    private const NO_DIFFERENCE = [
        'body', 'br', 'colgroup', 'div', 'font', 'p', 'span', 'tbody', 'tfoot', 'thead', 'wbr',
    ];

    /** @var list<array{kind: string, html: string}> */
    private array $blocks = [];

    /** The line of text that is being collected. */
    private string $line = '';

    private function __construct()
    {
    }

    /**
     * @param string $html What PageRenderer gives. Its addresses should be those that the CMS stores, not those for
     *                     visitors, because the copy is stored.
     *
     * @return array{intro: string, rest: string} The beginning up to and including the first paragraph, and what comes
     *                                            after it.
     */
    public static function of(string $html): array
    {
        $body   = HtmlReader::body($html);
        $blocks = $body === null ? [] : self::blocks($body);
        $end    = self::firstParagraph($blocks);
        $join   = static fn (array $some): string => implode("\n", array_column($some, 'html'));

        if ($end === null) {
            return ['intro' => $join($blocks), 'rest' => ''];
        }

        $rest = array_slice($blocks, $end + 1);

        // Lines alone are not worth a "Read more".
        return array_filter($rest, static fn (array $block): bool => $block['kind'] !== 'rule') === []
            ? ['intro' => $join($blocks), 'rest' => '']
            : ['intro' => $join(array_slice($blocks, 0, $end + 1)), 'rest' => $join($rest)];
    }

    /**
     * The same for two texts that say the same. Text editors rewrite HTML even if nobody changes a word, so spaces,
     * line breaks and paragraphs make no difference. Words, headings, formatting, links and images do.
     */
    public static function fingerprint(string $html): string
    {
        $body  = HtmlReader::body($html);
        $parts = '';

        if ($body !== null) {
            self::describe($body, $parts);
        }

        return hash('xxh128', $parts);
    }

    private static function describe(DOMNode $parent, string &$parts): void
    {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMText) {
                $parts .= preg_replace('/[\s\x{00A0}]+/u', '', $node->data);
                continue;
            }

            if (!$node instanceof DOMElement) {
                continue;
            }

            $tag = self::FORMATTING[$node->nodeName] ?? $node->nodeName;

            if (!in_array($tag, self::NO_DIFFERENCE, true)) {
                // Text editors may turn /contact into contact.
                $parts .= "\x01$tag " . ltrim($node->getAttribute('href') . $node->getAttribute('src'), '/') . "\x02";
            }

            self::describe($node, $parts);
        }
    }

    /**
     * @param list<array{kind: string, html: string}> $blocks
     */
    private static function firstParagraph(array $blocks): ?int
    {
        $short = null;

        foreach ($blocks as $i => $block) {
            if ($block['kind'] !== 'paragraph') {
                continue;
            }

            // A link alone is a button, not a paragraph.
            $text = trim(strip_tags((string) preg_replace('~<a\b.*?</a>~s', '', $block['html'])));

            if (count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []) >= self::WORDS) {
                return $i;
            }

            $short ??= $text === '' ? null : $i;
        }

        return $short;
    }

    /**
     * @return list<array{kind: string, html: string}>
     */
    private static function blocks(DOMElement $element): array
    {
        $copy = new self();
        $copy->children($element);
        $copy->endLine('line');

        return $copy->blocks;
    }

    private function children(DOMNode $parent): void
    {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMText) {
                $this->line .= self::escape($node->data);
            } elseif ($node instanceof DOMElement && !self::isHidden($node)) {
                $this->element($node);
            }
        }
    }

    private function element(DOMElement $element): void
    {
        $tag = $element->nodeName;

        if (in_array($tag, self::INLINE, true) && !self::holdsBlocks($element)) {
            $this->line .= self::inline($element);

            return;
        }

        $this->endLine('line');

        if ($element->getAttribute('role') === 'progressbar') {
            $this->add('line', 'p', self::escape(trim(
                $element->getAttribute('aria-label') . ' ' . $element->getAttribute('aria-valuenow')
            )) . '%');

            return;
        }

        if ($element->hasAttribute('data-video')) {
            $this->externalVideo($element);

            return;
        }

        if ($element->getAttribute('role') === 'tabpanel') {
            // The titles of all tabs stand together. Here, each one belongs to its own text.
            $title = $element->ownerDocument?->getElementById($element->getAttribute('aria-labelledby'));
            $this->add('line', 'p', $title === null ? '' : self::content($title), 'strong');
        }

        match (true) {
            isset(self::HEADINGS[$tag]) => $this->add('heading', self::HEADINGS[$tag], self::content($element)),
            $tag === 'p'                => $this->paragraph($element),
            $tag === 'hr'               => $this->blocks[] = ['kind' => 'rule', 'html' => '<hr>'],
            $tag === 'pre'              => $this->add('code', 'pre', self::escape($element->textContent), trim: false),
            $tag === 'ul', $tag === 'ol' => $this->list($element, $tag),
            $tag === 'dl'               => $this->inside($element, 'dl', 'list'),
            $tag === 'dt'               => $this->add('list', 'dt', self::content($element)),
            $tag === 'dd'               => $this->add('list', 'dd', self::blocksIn($element)),
            $tag === 'blockquote'       => $this->inside($element, 'blockquote', 'quote'),
            $tag === 'table'            => $this->table($element),
            $tag === 'summary'          => $this->add('line', 'p', self::content($element), 'strong'),
            $tag === 'video'            => $this->video($element),
            default                     => $this->transparent($element),
        };
    }

    private function paragraph(DOMElement $element): void
    {
        $this->children($element);
        $this->endLine('paragraph');
    }

    private function transparent(DOMElement $element): void
    {
        $this->children($element);
        $this->endLine('line');
    }

    private function inside(DOMElement $element, string $tag, string $kind): void
    {
        $this->add($kind, $tag, self::blocksIn($element));
    }

    private function list(DOMElement $list, string $tag): void
    {
        $html = '';

        foreach ($list->childNodes as $entry) {
            if ($entry instanceof DOMElement && $entry->nodeName === 'li' && !self::isHidden($entry)) {
                $text  = self::blocksIn($entry);
                $html .= $text === '' ? '' : "<li>$text</li>";
            }
        }

        $start = $list->getAttribute('start');

        if ($html !== '') {
            $start          = $tag === 'ol' && preg_match('/^-?\d{1,6}$/D', $start) ? " start=\"$start\"" : '';
            $this->blocks[] = ['kind' => 'list', 'html' => "<$tag$start>$html</$tag>"];
        }
    }

    private function table(DOMElement $table): void
    {
        $html = '';

        foreach ($table->getElementsByTagName('caption') as $caption) {
            $text  = self::content($caption);
            $html .= $text === '' ? '' : "<caption>$text</caption>";
            break;
        }

        foreach ($table->getElementsByTagName('tr') as $row) {
            $cells = '';

            foreach ($row->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array($cell->nodeName, ['td', 'th'], true)) {
                    $attributes = '';

                    foreach (['colspan', 'rowspan'] as $name) {
                        $value       = $cell->getAttribute($name);
                        $attributes .= preg_match('/^\d{1,3}$/D', $value) ? " $name=\"$value\"" : '';
                    }

                    $scope       = $cell->getAttribute('scope');
                    $attributes .= in_array($scope, ['col', 'row'], true) ? " scope=\"$scope\"" : '';
                    $cells      .= "<$cell->nodeName$attributes>" . self::content($cell) . "</$cell->nodeName>";
                }
            }

            $html .= $cells === '' ? '' : "<tr>$cells</tr>";
        }

        $this->add('table', 'table', $html);
    }

    private function video(DOMElement $video): void
    {
        $address = $video->getAttribute('src');

        foreach ($address === '' ? $video->getElementsByTagName('source') : [] as $source) {
            $address = $source->getAttribute('src');
            break;
        }

        if ($address !== '' && MediaUrl::isSafe($address)) {
            $title = $video->getAttribute('aria-label') ?: basename((string) parse_url($address, PHP_URL_PATH));
            $this->add('line', 'p', self::link($address, self::escape($title)));
        }
    }

    /**
     * Our notice in front of a video of another company is about loading it. Here, only the link to it makes sense.
     */
    private function externalVideo(DOMElement $element): void
    {
        foreach ($element->getElementsByTagName('a') as $link) {
            $title = $element->getAttribute('data-title') ?: $link->textContent;
            $this->add('line', 'p', self::link($link->getAttribute('href'), self::escape(trim($title))));

            return;
        }
    }

    /**
     * Ends the line of text, and keeps it if there is something in it.
     */
    private function endLine(string $kind): void
    {
        $line       = $this->line;
        $this->line = '';
        $this->add($kind, 'p', $line);
    }

    private function add(string $kind, string $tag, string $html, ?string $inside = null, bool $trim = true): void
    {
        $html = $trim ? self::trim($html) : $html;

        if (!self::isEmpty($html)) {
            $html           = $inside === null ? $html : "<$inside>$html</$inside>";
            $this->blocks[] = ['kind' => $kind, 'html' => "<$tag>$html</$tag>"];
        }
    }

    /**
     * What is inside an entry of a list or a quote. A single line needs no paragraph.
     */
    private static function blocksIn(DOMElement $element): string
    {
        $blocks = self::blocks($element);

        if (count($blocks) === 1 && $blocks[0]['kind'] === 'line') {
            return (string) preg_replace('~^<p>(.*)</p>$~s', '$1', $blocks[0]['html']);
        }

        return implode('', array_column($blocks, 'html'));
    }

    /**
     * Everything in an element as one line of text.
     */
    private static function content(DOMElement $element): string
    {
        return self::trim(self::inlineChildren($element, true));
    }

    private static function inlineChildren(DOMElement $element, bool $isTitle = false): string
    {
        $html = '';

        foreach ($element->childNodes as $node) {
            if ($node instanceof DOMText) {
                $html .= self::escape($node->data);
            } elseif ($node instanceof DOMElement && !self::isHidden($node, $isTitle)) {
                $html .= self::inline($node, $isTitle);
            }
        }

        return $html;
    }

    private static function inline(DOMElement $element, bool $isTitle = false): string
    {
        $tag = $element->nodeName;

        if ($tag === 'br') {
            return '<br>';
        }

        if ($tag === 'img') {
            return self::image($element);
        }

        $html = self::inlineChildren($element, $isTitle);

        if ($tag === 'a') {
            $address = $element->getAttribute('href');

            // Two buttons stand next to each other without a space between them.
            $space = $element->nextSibling instanceof DOMElement ? ' ' : '';

            return self::isEmpty($html) ? '' : self::link($address, $html) . $space;
        }

        if (isset(self::FORMATTING[$tag])) {
            $tag = self::FORMATTING[$tag];

            return self::isEmpty($html) ? $html : "<$tag>$html</$tag>";
        }

        // Classes that put something on its own line, and blocks where only a line of text can stand.
        $isBlock = preg_match('/(^|\s)d-block(\s|$)/', $element->getAttribute('class')) === 1;

        return $isBlock || !in_array($tag, self::INLINE, true) ? " $html " : $html;
    }

    private static function link(string $address, string $html): string
    {
        // Places inside the page are not in the copy.
        return $address === '' || $address[0] === '#' || !SafeUrl::isSafe($address)
            ? $html
            : '<a href="' . self::escape($address) . '">' . self::trim($html) . '</a>';
    }

    private static function image(DOMElement $image): string
    {
        $address = $image->getAttribute('src');

        if ($address === '' || !MediaUrl::isSafe($address)) {
            return '';
        }

        $html = '<img src="' . self::escape($address) . '" alt="' . self::escape($image->getAttribute('alt')) . '"';

        foreach (['width', 'height'] as $name) {
            $value = $image->getAttribute($name);
            $html .= preg_match('/^\d{1,5}$/D', $value) ? " $name=\"$value\"" : '';
        }

        return "$html>";
    }

    /**
     * @param bool $isTitle Whether the text of a button counts, because it is the title of something.
     */
    private static function isHidden(DOMElement $element, bool $isTitle = false): bool
    {
        $class = ' ' . $element->getAttribute('class') . ' ';

        if (in_array($element->nodeName, self::DROPPED, true)) {
            return !($isTitle && $element->nodeName === 'button');
        }

        // "data-code": raw HTML that waits until the visitor agrees.
        if (
            $element->hasAttribute('hidden')
            || $element->hasAttribute('data-code')
            || $element->getAttribute('role') === 'tablist'
        ) {
            return true;
        }

        if (str_contains($class, ' visually-hidden ')) {
            // "Enlarge image" says what a click does. But if nothing else is in a link, this is its name.
            return $element->parentNode instanceof DOMElement
                && $element->parentNode->getElementsByTagName('img')->length > 0;
        }

        // A closed modal is hidden, but its text belongs to the page.
        return $element->getAttribute('aria-hidden') === 'true' && !str_contains($class, ' modal ');
    }

    private static function holdsBlocks(DOMElement $element): bool
    {
        foreach ($element->getElementsByTagName('*') as $inside) {
            $tag = $inside->nodeName;

            if (!in_array($tag, self::INLINE, true) && !in_array($tag, self::DROPPED, true)) {
                // Only in SVG, where it does not count.
                if (!self::isInside($inside, self::DROPPED, $element)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param string[] $tags
     */
    private static function isInside(DOMElement $element, array $tags, DOMElement $end): bool
    {
        for ($node = $element->parentNode; $node !== null && !$node->isSameNode($end); $node = $node->parentNode) {
            if (in_array($node->nodeName, $tags, true)) {
                return true;
            }
        }

        return false;
    }

    private static function isEmpty(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html, '<img>'), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/^[\s\x{00A0}]*$/u', $text) === 1;
    }

    private static function trim(string $html): string
    {
        $html = (string) preg_replace('/[ \t\n\r\f]+/', ' ', $html);

        return trim((string) preg_replace('~^(\s*<br>)+|(<br>\s*)+$~', '', trim($html)));
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
