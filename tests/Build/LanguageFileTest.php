<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Build;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../build/language-file.php';

/**
 * Translators must find every text in the English language file.
 */
final class LanguageFileTest extends TestCase
{
    public function testItHoldsTheTextsOfAllElements(): void
    {
        self::assertStringEqualsFile(LANGUAGE_FILE, languageFile(), 'Run "composer texts"');
    }

    /**
     * Joomla shows a text wrongly, or not at all, if its line cannot be read or its key is there twice.
     */
    public function testEveryLineCanBeRead(): void
    {
        $keys = [];

        foreach (file(LANGUAGE_FILE, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            self::assertMatchesRegularExpression('/^(|;.*|[A-Z][A-Z0-9_]*="(?:[^"\\\\]|\\\\")*")$/', $line);
            $keys[] = (string) strstr($line, '="', true);
        }

        $keys = array_filter($keys);
        self::assertGreaterThan(1500, count($keys));
        self::assertSame(array_unique($keys), $keys);
        self::assertCount(count($keys), parse_ini_file(LANGUAGE_FILE, false, INI_SCANNER_RAW) ?: []);
    }
}
