<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Build;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\EditorSchema;
use Sitefactory\SFPageBuilder\Elements\Registry;

/**
 * Checks the files of the example add-on. tests/joomla/addons.php tests what it does.
 */
final class ExampleAddOnTest extends TestCase
{
    private const FOLDER = __DIR__ . '/../../examples/joomla/plg_sfpagebuilder_examplefaq';

    public function testItsElementAndFilesAreComplete(): void
    {
        $registry = Registry::builtIn();
        $registry->addDirectory(self::FOLDER . '/elements');
        $faq = $registry->get('example/faq');

        self::assertNotNull($faq);

        foreach ($faq->styles as $file) {
            self::assertFileExists(self::FOLDER . "/media/css/$file");
        }

        foreach ($faq->scripts as $file) {
            self::assertFileExists(self::FOLDER . "/media/js/$file");
        }

        $manifest = simplexml_load_file(self::FOLDER . '/examplefaq.xml');
        $listed   = [];

        foreach ([$manifest->files, $manifest->media] as $part) {
            foreach ($part->folder as $folder) {
                $path     = trim($part['folder'] . "/$folder", '/');
                $listed[] = $path;
                self::assertDirectoryExists(self::FOLDER . "/$path");
            }
        }

        self::assertEqualsCanonicalizing(
            ['elements', 'language', 'services', 'src', 'media/css', 'media/js'],
            $listed
        );
    }

    public function testTheDanishTranslationIsComplete(): void
    {
        $keys     = [];
        $registry = Registry::builtIn();
        $registry->addDirectory(self::FOLDER . '/elements');
        (new EditorSchema($registry, static function (string $key, string $text) use (&$keys): string {
            if (str_starts_with($key, 'example/')) {
                // As the page view in the administration does.
                $words  = preg_replace(['/(?<=[a-z0-9])(?=[A-Z])/', '/[^A-Za-z0-9]+/'], '_', $key);
                $keys[] = 'COM_SFPAGEBUILDER_ELEMENT_' . strtoupper((string) $words);
            }

            return $text;
        }))->toArray();
        $texts = parse_ini_file(self::FOLDER . '/language/da-DK/plg_sfpagebuilder_examplefaq.ini');

        self::assertGreaterThan(50, count($keys));
        self::assertEqualsCanonicalizing($keys, array_keys($texts));
    }
}
