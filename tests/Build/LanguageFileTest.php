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

    /**
     * The script that translators and AI agents check their work with.
     */
    public function testTheCheckForTranslationsFindsMistakes(): void
    {
        [$code, $output] = self::check(LANGUAGE_FILE);
        self::assertSame(0, $code, $output);
        self::assertStringContainsString(' 0 problems', $output);

        $file = (string) tempnam(sys_get_temp_dir(), 'bootcraft');
        file_put_contents($file, strtr((string) file_get_contents(LANGUAGE_FILE), [
            'COM_BOOTCRAFT_EDITOR_SAVE="Save"'       => 'COM_BOOTCRAFT_EDITOR_SAVE="Say "yes""',
            'COM_BOOTCRAFT_EDITOR_ADD_ELEMENT="Add %s"' => 'COM_BOOTCRAFT_EDITOR_ADD_ELEMENT="Add"',
            'COM_BOOTCRAFT_EDITOR_CUT='              => 'COM_BOOTCRAFT_EDITOR_KUT=',
        ]));
        [$code, $output] = self::check($file);
        unlink($file);

        self::assertSame(1, $code);
        self::assertStringContainsString('cannot be read: COM_BOOTCRAFT_EDITOR_SAVE=', $output);
        self::assertStringContainsString('EDITOR_ADD_ELEMENT needs exactly these placeholders: %s', $output);
        self::assertStringContainsString('unknown constant: COM_BOOTCRAFT_EDITOR_KUT', $output);
        self::assertStringContainsString('missing: COM_BOOTCRAFT_EDITOR_CUT=', $output);
    }

    /**
     * @return array{int, string}
     */
    private static function check(string $file): array
    {
        $script = dirname(__DIR__, 2) . '/build/check-translation.php';
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, $script, $file])), $output, $code);

        return [$code, implode("\n", $output)];
    }
}
