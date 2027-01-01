<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements;

use DOMDocument;
use DOMElement;

/**
 * Reads HTML that is only looked at. What people see must always be written again from a list of allowed tags.
 */
final class HtmlReader
{
    /** Nobody writes these in the middle of a text more than a few times by accident. */
    private const MAX_ROUNDS = 10;

    /**
     * @return DOMElement|null The body around everything in the HTML, or null if there is nothing that can be read.
     */
    public static function body(string $html): ?DOMElement
    {
        // A stray </body> would make the parser drop everything after it. Repeated, because removing one tag can join
        // the parts of another.
        for ($i = 0, $count = 1; $count > 0; $i++) {
            if ($i > self::MAX_ROUNDS) {
                return null;
            }

            $html = preg_replace('~</?(?:html|body)\b[^>]*>?~i', '', $html, -1, $count) ?? '';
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

        return $document->getElementsByTagName('body')->item(0);
    }
}
