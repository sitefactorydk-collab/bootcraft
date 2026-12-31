<?php

/**
 * Compares a translation with the English language file: missing and unknown constants, placeholders, and lines that
 * Joomla cannot read. It needs nothing but PHP.
 *
 * Usage: php build/check-translation.php <translated file> [English file]
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

/**
 * @param string[] $problems
 *
 * @return array<string, string> Constant => text.
 */
function readTexts(string $file, array &$problems): array
{
    $texts = [];

    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $i => $line) {
        $line = $i === 0 ? preg_replace('/^\xEF\xBB\xBF/', '', $line) : $line;

        if (trim((string) $line) === '' || str_starts_with((string) $line, ';')) {
            continue;
        }

        if (!preg_match('/^([A-Z][A-Z0-9_]*)="((?:[^"\\\\]|\\\\")*)"$/u', (string) $line, $parts)) {
            $problems[] = sprintf('line %d cannot be read: %s', $i + 1, $line);
        } elseif (isset($texts[$parts[1]])) {
            $problems[] = "$parts[1] is there twice";
        } else {
            $texts[$parts[1]] = $parts[2];
        }
    }

    return $texts;
}

/**
 * @return string[]
 */
function placeholders(string $text): array
{
    preg_match_all('/%(?:\d+\$)?[sd]|{{\w+}}/', $text, $found);
    sort($found[0]);

    return $found[0];
}

[, $translation, $source] = $argv + [
    null, null, __DIR__ . '/../joomla/component/administrator/language/en-GB/com_bootcraft.ini',
];

if ($translation === null || !is_file($translation) || !is_file($source)) {
    fwrite(STDERR, "Usage: php build/check-translation.php <translated file> [English file]\n");
    exit(2);
}

$problems   = [];
$english    = readTexts($source, $problems);
$translated = readTexts($translation, $problems);

foreach (array_diff_key($english, $translated) as $key => $text) {
    $problems[] = "missing: $key=\"$text\"";
}

foreach (array_diff_key($translated, $english) as $key => $text) {
    $problems[] = "unknown constant: $key";
}

foreach (array_intersect_key($translated, $english) as $key => $text) {
    // The build replaces this one, so a file from an installed website has the name instead.
    $expected = placeholders(str_replace('{{DISPLAY_NAME}}', '', $english[$key]));

    if (trim($text) === '' && $english[$key] !== '') {
        $problems[] = "empty: $key";
    } elseif (placeholders(str_replace('{{DISPLAY_NAME}}', '', $text)) !== $expected) {
        $problems[] = sprintf('%s needs exactly these placeholders: %s', $key, implode(' ', $expected) ?: 'none');
    }
}

$same = array_filter(
    array_intersect_key($translated, $english),
    static fn (string $text, string $key): bool => $text === $english[$key] && str_word_count($text) > 2,
    ARRAY_FILTER_USE_BOTH
);

echo implode("\n", $problems), $problems === [] ? '' : "\n";
printf("%d of %d texts, %d problems\n", count($translated), count($english), count($problems));
printf("%d longer texts are the same as in English %s\n", count($same), implode(', ', array_keys($same)));
exit($problems === [] ? 0 : 1);
