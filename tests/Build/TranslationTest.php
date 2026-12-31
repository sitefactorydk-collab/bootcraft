<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Build;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Administrator\Helper\ElementText;
use Sitefactory\Bootcraft\Elements\EditorSchema;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Elements\Templates;

/**
 * No text may be missing in German or Danish. A new text in English fails here until it is translated.
 */
final class TranslationTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** The main file. It also translates the texts of our elements, which are English in packages/elements. */
    private const MAIN = 'joomla/component/administrator/language/en-GB/com_bootcraft.ini';

    public static function setUpBeforeClass(): void
    {
        defined('_JEXEC') || define('_JEXEC', 1);
        require_once self::ROOT . '/joomla/component/administrator/src/Helper/ElementText.php';
    }

    /**
     * @dataProvider files
     */
    public function testEveryTextIsTranslated(string $file, string $language): void
    {
        $english    = self::read($file) + ($file === self::MAIN ? self::textsOfElements() : []);
        $translated = self::read(str_replace('en-GB', $language, $file));

        self::assertSame([], array_diff_key($english, $translated), "Missing in $language");
        self::assertSame([], array_diff_key($translated, $english), "No longer used, but still in $language");

        foreach ($translated as $key => $text) {
            self::assertNotSame('', trim($text), $key);
            self::assertSame(self::placeholders($english[$key]), self::placeholders($text), $key);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function files(): iterable
    {
        $files = [
            self::MAIN,
            'joomla/component/administrator/language/en-GB/com_bootcraft.sys.ini',
            'joomla/component/site/language/en-GB/com_bootcraft.ini',
            'joomla/package/language/en-GB/pkg_bootcraft.sys.ini',
            'joomla/plugins/webservices/bootcraft/language/en-GB/plg_webservices_bootcraft.sys.ini',
        ];

        foreach ($files as $file) {
            foreach (['de-DE', 'da-DK'] as $language) {
                yield "$language of " . basename($file) . ' in ' . dirname($file, 3) => [$file, $language];
            }
        }
    }

    public function testNoFileIsForgotten(): void
    {
        $all = [];

        foreach (['joomla/*', 'joomla/*/*', 'joomla/*/*/*'] as $folder) {
            foreach (glob(self::ROOT . "/$folder/language/en-GB/*.ini") ?: [] as $file) {
                $all[] = substr($file, strlen(self::ROOT) + 1);
            }
        }

        self::assertEqualsCanonicalizing(
            array_unique(array_column(iterator_to_array(self::files()), 0)),
            $all
        );
    }

    /**
     * Joomla shows a text wrongly, or not at all, if its line cannot be read.
     */
    public function testEveryLineCanBeRead(): void
    {
        foreach (self::files() as [$file, $language]) {
            $lines = file(self::ROOT . '/' . str_replace('en-GB', $language, $file), FILE_IGNORE_NEW_LINES) ?: [];
            $keys  = [];

            foreach ($lines as $line) {
                self::assertMatchesRegularExpression('/^(|;.*|[A-Z][A-Z0-9_]*="(?:[^"\\\\]|\\\\")*")$/', $line);
                $keys[] = strstr($line, '="', true) ?: null;
            }

            $keys = array_filter($keys);
            self::assertSame(array_unique($keys), $keys);
        }
    }

    /**
     * The same key for two different texts would show one of them in the wrong place.
     */
    public function testKeysOfElementsAreNotShared(): void
    {
        $paths = [];

        foreach (array_keys(self::pathsOfElements()) as $path) {
            $paths[ElementText::key($path)][] = $path;
        }

        self::assertSame([], array_filter($paths, static fn (array $all): bool => count($all) > 1));
    }

    /**
     * @return array<string, string> Key => English text.
     */
    private static function textsOfElements(): array
    {
        $texts = [];

        foreach (self::pathsOfElements() as $path => $english) {
            $texts[ElementText::key((string) $path)] = $english;
        }

        foreach (Templates::all() as $name => $template) {
            $key                        = 'COM_BOOTCRAFT_TEMPLATE_' . strtoupper(str_replace('-', '_', $name));
            $texts["{$key}_TITLE"]       = $template['title'];
            $texts["{$key}_DESCRIPTION"] = $template['description'];
        }

        return $texts;
    }

    /**
     * Everything that the editor asks a translation for.
     *
     * @return array<string, string>
     */
    private static function pathsOfElements(): array
    {
        $paths  = [];
        $schema = new EditorSchema(
            Registry::builtIn(),
            static function (string $path, string $english) use (&$paths): string {
                return $paths[$path] = $english;
            }
        );
        $schema->toArray();

        return $paths;
    }

    /**
     * @return array<string, string>
     */
    private static function read(string $file): array
    {
        $texts = parse_ini_file(self::ROOT . "/$file", false, INI_SCANNER_RAW);
        self::assertIsArray($texts, $file);

        return $texts;
    }

    /**
     * @return string[]
     */
    private static function placeholders(string $text): array
    {
        preg_match_all('/%(?:\d+\$)?[sd]|{{\w+}}/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    }
}
