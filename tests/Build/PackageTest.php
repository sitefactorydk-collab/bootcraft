<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Build;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;
use Sitefactory\Bootcraft\Elements\Registry;
use ZipArchive;

/**
 * Builds the package and checks what is inside.
 */
final class PackageTest extends TestCase
{
    private const VERSION = '9.8.7';

    private const SHARED = [
        'elements/definitions', 'elements/resources', 'elements/src', 'elements/src/Setting', 'elements/starters',
        'elements/templates', 'mcp/resources', 'mcp/src', 'mcp/src/Http', 'mcp/src/OAuth', 'renderer/src',
        'transfer/src',
    ];

    private static string $directory;

    /** @var array<string, string> Path => content */
    private static array $package;

    /** @var array<string, string> Path => content */
    private static array $component;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir() . '/bootcraft-' . bin2hex(random_bytes(6));

        [$exitCode, $output] = self::build(self::VERSION);
        self::assertSame(0, $exitCode, $output);

        self::$package = self::readZip(self::$directory . '/pkg_bootcraft-' . self::VERSION . '.zip');

        $inner = self::$directory . '/component.zip';
        file_put_contents($inner, self::$package['packages/com_bootcraft.zip']);
        self::$component = self::readZip($inner);
    }

    public static function tearDownAfterClass(): void
    {
        array_map('unlink', glob(self::$directory . '/*') ?: []);
        rmdir(self::$directory);
    }

    public function testBothManifestsCarryTheBuildVersion(): void
    {
        self::assertSame(self::VERSION, (string) $this->manifest(self::$package, 'pkg_bootcraft.xml')->version);
        self::assertSame(self::VERSION, (string) $this->manifest(self::$component, 'bootcraft.xml')->version);
    }

    public function testNoMarkersAreLeft(): void
    {
        foreach (self::$package + self::$component as $path => $content) {
            if (preg_match('/\.(xml|ini|json)$/', $path)) {
                self::assertStringNotContainsString('{{', $content, $path);
            }
        }
    }

    /**
     * @dataProvider parts
     */
    public function testComponentManifestListsExactlyTheFiles(string $folder): void
    {
        $manifest = $this->manifest(self::$component, 'bootcraft.xml');
        $files    = match ($folder) {
            'site'  => $manifest->files,
            'media' => $manifest->media,
            'api'   => $manifest->api->files,
            default => $manifest->administration->files,
        };
        $listed   = [];

        self::assertSame($folder, (string) $files['folder']);

        foreach ($files->children() as $entry) {
            $listed[] = (string) $entry;
        }

        $present = [];

        foreach (array_keys(self::$component) as $path) {
            if (str_starts_with($path, "$folder/")) {
                $present[explode('/', $path)[1]] = true;
            }
        }

        self::assertEqualsCanonicalizing(array_keys($present), $listed);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function parts(): array
    {
        return [
            'administration' => ['administrator'], 'site' => ['site'], 'media' => ['media'], 'api' => ['api'],
        ];
    }

    public function testSharedCodeIsIncluded(): void
    {
        foreach (self::SHARED as $folder) {
            $files = glob(dirname(__DIR__, 2) . "/packages/$folder/*.*") ?: [];
            self::assertNotEmpty($files);

            foreach ($files as $file) {
                $path = "administrator/packages/$folder/" . basename($file);
                // Only the guard is added, and no line moves.
                $content = str_replace(" defined('_JEXEC') or die;", '', self::$component[$path] ?? '', $guards);
                self::assertStringEqualsFile($file, $content, $path);
                self::assertSame(str_ends_with($file, '.php') ? 1 : 0, $guards, $path);
            }
        }
    }

    /**
     * Joomla's directory of extensions asks for this in every PHP file.
     */
    public function testEveryPhpFileHasAGuardAndALicence(): void
    {
        $files = self::$component;

        $names = ['plg_finder_bootcraft', 'plg_system_bootcraft', 'plg_webservices_bootcraft', 'mod_bootcraft'];

        foreach ($names as $name) {
            $file = self::$directory . '/part.zip';
            file_put_contents($file, self::$package["packages/$name.zip"]);

            foreach (self::readZip($file) as $path => $content) {
                $files["$name/$path"] = $content;
            }
        }

        $files  += self::$package;
        $checked = 0;

        foreach ($files as $path => $content) {
            if (str_ends_with($path, '.php')) {
                self::assertStringContainsString("defined('_JEXEC') or die;", $content, $path);
                self::assertStringContainsString('@license    GPL-2.0-or-later', $content, $path);
                self::assertStringContainsString('@copyright  (C) ', $content, $path);
                $checked++;
            }
        }

        self::assertGreaterThan(180, $checked);
    }

    public function testEditorIsIncludedAndLoadsNothingFromElsewhere(): void
    {
        $assets = json_decode(self::$component['media/joomla.asset.json'], true, 8, JSON_THROW_ON_ERROR);

        self::assertSame(self::VERSION, $assets['version']);

        foreach ($assets['assets'] as $asset) {
            $folder = $asset['type'] === 'style' ? 'css' : 'js';
            self::assertArrayHasKey("media/$folder/" . basename($asset['uri']), self::$component);
        }

        self::assertDoesNotMatchRegularExpression(
            '~(?:url\(|@import)\s*["\']?(?:https?:)?//~',
            self::$component['media/css/editor.min.css']
        );

        foreach (['grapesjs', 'backbone', 'underscore', 'codemirror', 'Oliver Sartun'] as $name) {
            self::assertStringContainsString($name, self::$component['media/licenses.txt']);
        }
    }

    public function testTheFilesOfOurElementsAreIncluded(): void
    {
        $found = 0;

        foreach (Registry::builtIn()->all() as $definition) {
            foreach (['css' => $definition->styles, 'js' => $definition->scripts] as $folder => $names) {
                foreach ($names as $name) {
                    $content = self::$component["media/$folder/$name"] ?? '';
                    self::assertNotSame('', $content, "$folder/$name");
                    self::assertDoesNotMatchRegularExpression('~(?:url\(|@import)~', $content);
                    $found++;
                }
            }
        }

        self::assertGreaterThan(3, $found);
    }

    public function testDatabaseFilesExistAndGiveTheSameTables(): void
    {
        $manifest = $this->manifest(self::$component, 'bootcraft.xml');
        $install  = self::$component['administrator/' . $manifest->install->sql->file];
        $remove   = self::$component['administrator/' . $manifest->uninstall->sql->file];
        $updates  = '';

        foreach (self::$component as $path => $content) {
            $updates .= str_starts_with($path, 'administrator/sql/updates/mysql/') ? $content : '';
        }

        preg_match_all('/CREATE TABLE IF NOT EXISTS (`#__\w+`)/', $install, $created);
        self::assertNotEmpty($created[1]);

        foreach ($created[1] as $table) {
            self::assertStringContainsString("CREATE TABLE IF NOT EXISTS $table", $updates);
            self::assertStringContainsString("DROP TABLE IF EXISTS $table", $remove);
        }

        // Updates must never remove what users have made.
        self::assertDoesNotMatchRegularExpression('/\b(DROP|TRUNCATE|DELETE)\b/i', $updates);
    }

    public function testPackageManifestFilesExist(): void
    {
        $manifest = $this->manifest(self::$package, 'pkg_bootcraft.xml');

        self::assertArrayHasKey((string) $manifest->scriptfile, self::$package);

        foreach ($manifest->files->file as $file) {
            self::assertArrayHasKey('packages/' . $file, self::$package);
        }

        foreach ($manifest->languages->language as $file) {
            self::assertArrayHasKey('language/' . $file, self::$package);
        }
    }

    public function testThePluginsAreComplete(): void
    {
        foreach (['finder', 'system', 'webservices'] as $group) {
            $file = self::$directory . "/$group.zip";
            file_put_contents($file, self::$package["packages/plg_{$group}_bootcraft.zip"]);
            $plugin   = self::readZip($file);
            $manifest = $this->manifest($plugin, 'bootcraft.xml');
            $texts    = "language/en-GB/plg_{$group}_bootcraft.sys.ini";

            self::assertSame(self::VERSION, (string) $manifest->version);
            self::assertSame($group, (string) $manifest['group']);
            self::assertArrayHasKey((string) $manifest->scriptfile, $plugin);
            self::assertArrayHasKey('services/provider.php', $plugin);
            self::assertStringContainsString((string) $manifest->description . '="', $plugin[$texts] ?? '');
            self::assertStringNotContainsString('{{', $plugin[$texts]);
        }
    }

    public function testTheModuleIsComplete(): void
    {
        $file = self::$directory . '/module.zip';
        file_put_contents($file, self::$package['packages/mod_bootcraft.zip']);
        $module   = self::readZip($file);
        $manifest = $this->manifest($module, 'mod_bootcraft.xml');
        $folders  = array_map(strval(...), iterator_to_array($manifest->files->folder, false));
        $present  = array_unique(array_map(static fn (string $path): string => explode('/', $path)[0], array_keys(
            array_filter($module, static fn (string $path): bool => str_contains($path, '/'), ARRAY_FILTER_USE_KEY)
        )));

        self::assertSame(self::VERSION, (string) $manifest->version);
        self::assertEqualsCanonicalizing($present, $folders);
        self::assertArrayHasKey('services/provider.php', $module);

        foreach (['mod_bootcraft.ini', 'mod_bootcraft.sys.ini'] as $name) {
            $texts = $module["language/en-GB/$name"] ?? '';
            self::assertStringContainsString((string) $manifest->description . '="', $texts);
            self::assertStringNotContainsString('{{', $texts);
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
                preg_match_all('/\bCOM_BOOTCRAFT[A-Z0-9_]*\b/', $content, $matches);
                $used = array_merge($used, $matches[0]);
            }
        }

        // The start of keys that Joomla or our code completes.
        $used = array_diff($used, [
            'COM_BOOTCRAFT_PAGES', 'COM_BOOTCRAFT_PROBLEM_', 'COM_BOOTCRAFT_EDITOR_',
            'COM_BOOTCRAFT_ELEMENT_', 'COM_BOOTCRAFT_ELEMENT_HEADING_SETTINGS_LEVEL_TITLE',
            'COM_BOOTCRAFT_TEMPLATE_', 'COM_BOOTCRAFT_TRANSFER_ERROR_', 'COM_BOOTCRAFT_TRANSFER_LOOK_',
        ]);

        foreach (['PUBLISHED', 'UNPUBLISHED', 'TRASHED', 'DELETED', 'CHECKED_IN'] as $action) {
            array_push(
                $used,
                "COM_BOOTCRAFT_PAGES_N_ITEMS_$action",
                "COM_BOOTCRAFT_PAGES_N_ITEMS_{$action}_1"
            );
        }

        foreach (['TITLE', 'CONTENT', 'BUTTON_ADD'] as $part) {
            $used[] = "COM_BOOTCRAFT_PAGES_EMPTYSTATE_$part";
        }

        // Every reason to refuse a page has a message.
        $reader = self::$component['administrator/packages/elements/src/PageReader.php'];
        preg_match_all("/'([a-z]+(?:_[a-z]+)+)'/", $reader, $codes);
        self::assertContains('unknown_type', $codes[1]);

        foreach ($codes[1] as $code) {
            $used[] = 'COM_BOOTCRAFT_PROBLEM_' . strtoupper($code);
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
