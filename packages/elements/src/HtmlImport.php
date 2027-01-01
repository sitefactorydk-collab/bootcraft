<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements;

use DOMElement;
use DOMNode;
use DOMText;

/**
 * Turns a text that was written in another editor into a page, so that nobody has to start again: one section with
 * text, images, tables and dividers. What has no element here is left out and listed, so that people can decide.
 */
final class HtmlImport
{
    /** These become an element of their own, or are left out. */
    private const SPECIAL = [
        'applet', 'audio', 'button', 'canvas', 'embed', 'form', 'hr', 'iframe', 'img', 'input', 'math', 'object',
        'script', 'select', 'style', 'svg', 'table', 'textarea', 'video',
    ];

    /** What the text element accepts. */
    private const MAX_TEXT = 100000;

    private const MAX_ROWS = 200;

    private const MAX_COLUMNS = 20;

    private const MAX_CELL = 1000;

    private const MAX_CAPTION = 300;

    /** @var list<array<string, mixed>> */
    private array $elements = [];

    /** @var array<string, true> */
    private array $lost = [];

    private string $text = '';

    private int $number = 0;

    private function __construct()
    {
    }

    /**
     * @return array{page: string, lost: string[]} The page as JSON, which still has to go through PageReader, and the
     *                                             tags that could not be taken over as they are.
     */
    public static function from(string $html): array
    {
        $import = new self();
        $body   = HtmlReader::body($html);

        if ($body !== null) {
            $import->children($body);
        }

        $import->endText();
        $root = $import->elements === [] ? [] : [$import->element('section', [], $import->elements)];

        return [
            'page' => json_encode(
                ['schemaVersion' => Page::SCHEMA_VERSION, 'root' => $root],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            ),
            'lost' => array_keys($import->lost),
        ];
    }

    private function children(DOMNode $parent): void
    {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMText) {
                $this->text .= htmlspecialchars($node->data, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
            } elseif ($node instanceof DOMElement) {
                $this->node($node);
            }
        }
    }

    private function node(DOMElement $node): void
    {
        $tag = $node->nodeName;

        if (in_array($tag, self::SPECIAL, true)) {
            match ($tag) {
                'img'   => $this->image($node),
                'hr'    => $this->rule($node),
                'table' => $this->table($node),
                default => $this->lost[$tag] = true,
            };

            return;
        }

        if (!self::holdsSpecial($node)) {
            $this->text .= (string) $node->ownerDocument?->saveHTML($node);

            return;
        }

        // An image in the middle of a paragraph divides it.
        $isLine      = in_array($tag, RichText::BLOCKS, true) || $tag === 'h1';
        $this->text .= $isLine ? '<p>' : '';
        $this->children($node);
        $this->text .= $isLine ? '</p>' : '';
    }

    private static function holdsSpecial(DOMElement $node): bool
    {
        foreach (self::SPECIAL as $tag) {
            if ($node->getElementsByTagName($tag)->length > 0) {
                return true;
            }
        }

        return false;
    }

    private function image(DOMElement $image): void
    {
        $address = $image->getAttribute('src');

        if ($address === '' || !MediaUrl::isSafe($address)) {
            $this->lost['img'] = true;

            return;
        }

        $link = $image->parentNode instanceof DOMElement && $image->parentNode->nodeName === 'a'
            ? $image->parentNode
            : null;
        $href = (string) $link?->getAttribute('href');

        $this->add('image', [
            'image' => [
                'src'    => $address,
                'width'  => self::size($image->getAttribute('width')),
                'height' => self::size($image->getAttribute('height')),
            ],
            'alt'   => self::line($image->getAttribute('alt'), 300),
            'link'  => [
                'url'    => SafeUrl::isSafe($href) ? $href : '',
                'newTab' => $link?->getAttribute('target') === '_blank',
            ],
        ]);
    }

    private function rule(DOMElement $rule): void
    {
        // Joomla's "Read more". The beginning for lists is chosen in another way here.
        if ($rule->getAttribute('id') !== 'system-readmore') {
            $this->add('divider', []);
        }
    }

    /**
     * Our tables hold plain text. If a table has more, people are told to look at it.
     */
    private function table(DOMElement $table): void
    {
        $rows    = [];
        $columns = 0;

        foreach ($table->getElementsByTagName('tr') as $row) {
            $cells = [];

            foreach ($row->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array($cell->nodeName, ['td', 'th'], true)) {
                    $text    = self::line($cell->textContent, self::MAX_CELL);
                    $cells[] = ['text' => $text];

                    if (
                        $cell->getElementsByTagName('*')->length > 0
                        || $cell->hasAttribute('colspan')
                        || $cell->hasAttribute('rowspan')
                        || mb_strlen(trim($cell->textContent)) > self::MAX_CELL
                    ) {
                        $this->lost['table'] = true;
                    }
                }
            }

            $columns = max($columns, count($cells));
            $rows[]  = $cells;
        }

        if ($columns === 0) {
            return;
        }

        if ($columns > self::MAX_COLUMNS || count($rows) > self::MAX_ROWS) {
            $this->lost['table'] = true;
        }

        $columns = min($columns, self::MAX_COLUMNS);
        $first   = $table->getElementsByTagName('tr')->item(0);
        $caption = $table->getElementsByTagName('caption')->item(0);

        $this->add('table', [
            'rows'      => array_map(
                static fn (array $cells): array => [
                    'cells' => array_slice(array_pad($cells, $columns, ['text' => '']), 0, $columns),
                ],
                array_slice($rows, 0, self::MAX_ROWS)
            ),
            'caption'   => self::line((string) $caption?->textContent, self::MAX_CAPTION),
            'headerRow' => $first !== null && $first->getElementsByTagName('td')->length === 0,
        ]);
    }

    /**
     * @param array<string, mixed> $props
     */
    private function add(string $type, array $props): void
    {
        // The paragraph around an image ends here and goes on after it.
        $open        = substr_count($this->text, '<p>') > substr_count($this->text, '</p>');
        $this->text .= $open ? '</p>' : '';
        $this->endText();
        $this->elements[] = $this->element($type, $props);
        $this->text       = $open ? '<p>' : '';
    }

    private function endText(): void
    {
        // The title of the article is the only heading of the first level.
        $html       = (string) preg_replace('~<(/?)h1\b~i', '<$1h2', $this->text);
        $html       = trim((string) preg_replace('~<p>\s*</p>~', '', RichText::clean($html)));
        $this->text = '';

        if (RichText::isEmpty($html)) {
            return;
        }

        foreach (self::divide($html) as $part) {
            $this->elements[] = $this->element('text', ['content' => $part]);
        }
    }

    /**
     * Very long texts become several elements, divided between two paragraphs.
     *
     * @return string[]
     */
    private static function divide(string $html): array
    {
        if (mb_strlen($html) <= self::MAX_TEXT) {
            return [$html];
        }

        $parts = [''];

        foreach (preg_split('~(?<=</p>|</h2>|</h3>)(?=\s*<(?:p|h2|h3)>)~', $html) ?: [] as $block) {
            $last = count($parts) - 1;

            if ($parts[$last] !== '' && mb_strlen($parts[$last] . $block) > self::MAX_TEXT) {
                $parts[] = $block;
            } else {
                $parts[$last] .= $block;
            }
        }

        return $parts;
    }

    /**
     * @param array<string, mixed>       $props
     * @param list<array<string, mixed>> $children
     *
     * @return array<string, mixed>
     */
    private function element(string $type, array $props, array $children = []): array
    {
        return [
            'id'       => 'text-' . ++$this->number,
            'type'     => $type,
            'version'  => Registry::builtIn()->get($type)->version ?? 1,
            'props'    => (object) $props,
            'children' => $children,
        ];
    }

    private static function size(string $value): int
    {
        return preg_match('/^\d{1,5}$/D', $value) ? (int) $value : 0;
    }

    private static function line(string $text, int $length): string
    {
        return mb_substr(trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $text)), 0, $length);
    }
}
