<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Build;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;
use ZipArchive;

/**
 * Builds the package and checks what is inside.
 */
final class PackageTest extends TestCase
{
    private const VERSION = '9.8.7';

    private static string $directory;

    /** @var array<string, string> Path => content */
    private static array $package;

    /** @var array<string, string> Path => content */
    private static array $component;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir() . '/sfpb-' . bin2hex(random_bytes(6));

        [$exitCode, $output] = self::build(self::VERSION);
        self::assertSame(0, $exitCode, $output);

        self::$package = self::readZip(self::$directory . '/pkg_sfpagebuilder-' . self::VERSION . '.zip');

        $inner = self::$directory . '/component.zip';
        file_put_contents($inner, self::$package['packages/com_sfpagebuilder.zip']);
        self::$component = self::readZip($inner);
    }

    public static function tearDownAfterClass(): void
    {
        array_map('unlink', glob(self::$directory . '/*') ?: []);
        rmdir(self::$directory);
    }

    public function testBothManifestsCarryTheBuildVersion(): void
    {
        self::assertSame(self::VERSION, (string) $this->manifest(self::$package, 'pkg_sfpagebuilder.xml')->version);
        self::assertSame(self::VERSION, (string) $this->manifest(self::$component, 'sfpagebuilder.xml')->version);
    }

    public function testNoMarkersAreLeft(): void
    {
        foreach (self::$package + self::$component as $path => $content) {
            if (preg_match('/\.(xml|ini)$/', $path)) {
                self::assertStringNotContainsString('{{', $content, $path);
            }
        }
    }

    public function testComponentManifestListsExactlyTheAdministrationFiles(): void
    {
        $manifest = $this->manifest(self::$component, 'sfpagebuilder.xml');
        $listed   = [];

        foreach ($manifest->administration->files->children() as $entry) {
            $listed[] = (string) $entry;
        }

        $present = [];

        foreach (array_keys(self::$component) as $path) {
            if (str_starts_with($path, 'administrator/')) {
                $present[explode('/', $path)[1]] = true;
            }
        }

        self::assertEqualsCanonicalizing(array_keys($present), $listed);
    }

    public function testPackageManifestFilesExist(): void
    {
        $manifest = $this->manifest(self::$package, 'pkg_sfpagebuilder.xml');

        self::assertArrayHasKey((string) $manifest->scriptfile, self::$package);

        foreach ($manifest->files->file as $file) {
            self::assertArrayHasKey('packages/' . $file, self::$package);
        }

        foreach ($manifest->languages->language as $file) {
            self::assertArrayHasKey('language/' . $file, self::$package);
        }
    }

    public function testLicenceIsIncluded(): void
    {
        self::assertStringContainsString('GNU GENERAL PUBLIC LICENSE', self::$package['LICENSE']);
        self::assertStringContainsString('GNU GENERAL PUBLIC LICENSE', self::$component['LICENSE']);
    }

    public function testEveryUsedLanguageKeyIsTranslated(): void
    {
        $translated = [];
        $used       = [];

        foreach (self::$component as $path => $content) {
            if (str_ends_with($path, '.ini')) {
                $translated += parse_ini_string($content, false, INI_SCANNER_RAW) ?: [];
            } elseif (preg_match('/\.(php|xml)$/', $path)) {
                preg_match_all('/\bCOM_SFPAGEBUILDER[A-Z0-9_]*\b/', $content, $matches);
                $used = array_merge($used, $matches[0]);
            }
        }

        self::assertNotEmpty($used);
        self::assertSame([], array_values(array_diff(array_unique($used), array_keys($translated))));
    }

    public function testInvalidVersionIsRejected(): void
    {
        [$exitCode, $output] = self::build('1.0/../evil');

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('Invalid version', $output);
    }

    /**
     * @return array{int, string}
     */
    private static function build(string $version): array
    {
        exec(
            sprintf(
                '%s %s --version=%s --output=%s 2>&1',
                escapeshellarg(PHP_BINARY),
                escapeshellarg(dirname(__DIR__, 2) . '/build/build.php'),
                escapeshellarg($version),
                escapeshellarg(self::$directory)
            ),
            $output,
            $exitCode
        );

        return [$exitCode, implode("\n", $output)];
    }

    /**
     * @return array<string, string>
     */
    private static function readZip(string $file): array
    {
        $zip = new ZipArchive();
        self::assertTrue($zip->open($file), "Cannot open $file");

        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }

        $zip->close();

        return $files;
    }

    /**
     * @param array<string, string> $files
     */
    private function manifest(array $files, string $name): SimpleXMLElement
    {
        self::assertArrayHasKey($name, $files);

        return new SimpleXMLElement($files[$name]);
    }
}
