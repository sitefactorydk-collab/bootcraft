<?php

/**
 * @package    Example FAQ
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Example\Plugin\SFPageBuilder\Examplefaq\Output;

use Joomla\CMS\Uri\Uri;
use Sitefactory\SFPageBuilder\Renderer\ElementContext;
use Sitefactory\SFPageBuilder\Renderer\ElementOutput;

defined('_JEXEC') or die;

/**
 * What the template of the FAQ cannot do: readable anchors, and the questions as data for search engines.
 */
final class FaqOutput extends ElementOutput
{
    /** The tags that Google accepts in an answer. */
    private const TAGS = [
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'br', 'ol', 'ul', 'li', 'a', 'p', 'b', 'strong', 'i', 'em',
    ];

    private const LETTERS = [
        'æ' => 'ae', 'ø' => 'oe', 'å' => 'aa', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e',
        'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'ó' => 'o', 'ò' => 'o', 'í' => 'i', 'ú' => 'u',
    ];

    public function prepare(array $props, ElementContext $context): array
    {
        foreach ($props['categories'] as $c => $category) {
            foreach ($category['questions'] as $q => $question) {
                $anchor = $props['deepLinks'] && self::isShown($category, $question)
                    ? $context->uniqueId(self::anchor($question['anchor'], $question['question'], "$c-$q"))
                    : '';

                $props['categories'][$c]['questions'][$q]['anchor'] = $anchor;
            }
        }

        return $props;
    }

    public function finish(string $html, array $props, ElementContext $context): string
    {
        if ($html === '' || !$props['schema']) {
            return $html;
        }

        $entities = [];

        foreach ($props['categories'] as $category) {
            foreach ($category['questions'] as $question) {
                $answer = $context->richText($question['answer']);
                $answer = trim((string) preg_replace('/\s+/u', ' ', strip_tags($answer, self::TAGS)));

                if (trim(strip_tags($answer)) !== '' && self::isShown($category, $question)) {
                    $entities[] = [
                        '@type'          => 'Question',
                        'name'           => trim($question['question']),
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => self::withFullAddresses($answer)],
                    ];
                }
            }
        }

        if ($entities === []) {
            return $html;
        }

        // JSON_HEX_TAG, so that no text can end the script.
        $json = json_encode(
            ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $entities],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG
        );

        return "$html<script type=\"application/ld+json\">$json</script>";
    }

    /**
     * The same rule as in the template.
     *
     * @param array<string, mixed> $category
     * @param array<string, mixed> $question
     */
    private static function isShown(array $category, array $question): bool
    {
        return $category['visible'] && $question['visible'] && trim($question['question']) !== '';
    }

    /**
     * "Æbler & ål" becomes "aebler-aal".
     */
    private static function anchor(string $typed, string $question, string $position): string
    {
        $text = mb_strtolower(trim($typed) !== '' ? $typed : $question, 'UTF-8');
        $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtr($text, self::LETTERS)), '-');

        // An id should start with a letter.
        return match (true) {
            $text === ''                          => "faq-$position",
            preg_match('/^[a-z]/', $text) === 1   => $text,
            default                               => "faq-$text",
        };
    }

    private static function withFullAddresses(string $html): string
    {
        $host = Uri::getInstance()->toString(['scheme', 'host', 'port']);

        return (string) preg_replace_callback(
            '~(?<= href=")(?![a-z][a-z0-9+.-]*:|//|#)[^"]*~i',
            static fn (array $match): string => str_starts_with($match[0], '/')
                ? $host . $match[0]
                : Uri::root() . $match[0],
            $html
        );
    }
}
