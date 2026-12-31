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
use ZipArchive;

/**
 * Builds the package with an update server, and checks what Joomla will read.
 */
final class UpdateFeedTest extends TestCase
{
    private const SERVER = 'https://updates.example.com/pkg/extension.xml';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/bootcraft-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            array_map('unlink', glob("$this->directory/*") ?: []);
            rmdir($this->directory);
        }
    }

    public function testTheFeedDescribesExactlyThePackage(): void
    {
        [$exitCode, $output] = $this->build(self::SERVER, 'https://example.com/v{version}/');
        self::assertSame(0, $exitCode, $output);

        $update = (new SimpleXMLElement((string) file_get_contents("$this->directory/extension.xml")))->update;
        $file   = 'pkg_bootcraft-9.8.7.zip';

        self::assertSame('9.8.7', (string) $update->version);
        self::assertSame("https://example.com/v9.8.7/$file", (string) $update->downloads->downloadurl);
        self::assertSame(hash_file('sha512', "$this->directory/$file"), (string) $update->sha512);

        $manifest = $this->manifest();
        self::assertSame(self::SERVER, (string) $manifest->updateservers->server);
        self::assertSame('extension', (string) $manifest->updateservers->server['type']);
        // Joomla only finds the installed package if these fit.
        self::assertSame('pkg_' . $manifest->packagename, (string) $update->element);
        self::assertSame((string) $manifest['type'], (string) $update->type);
    }

    public function testTheFeedReachesTheRightJoomlaAndPhpVersions(): void
    {
        $this->build(self::SERVER, 'https://example.com');
        $update  = (new SimpleXMLElement((string) file_get_contents("$this->directory/extension.xml")))->update;
        $pattern = '/^' . $update->targetplatform['version'] . '/';

        $versions = ['5.4.0' => 1, '5.4.12' => 1, '6.0.0' => 1, '6.2.2' => 1, '5.3.4' => 0, '7.0.0' => 0];

        foreach ($versions as $version => $fits) {
            self::assertSame($fits, preg_match($pattern, $version), $version);
        }

        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/joomla/package/script.php');
        self::assertStringContainsString("\$minimumPhp = '$update->php_minimum'", $script);
        // By default, Joomla hides versions that are marked as a beta.
        self::assertFalse(isset($update->tags));
    }

    public function testWithoutAnAddressThereIsNoUpdateServer(): void
    {
        [$exitCode, $output] = $this->build('none', 'https://example.com');

        self::assertSame(0, $exitCode, $output);
        self::assertFileDoesNotExist("$this->directory/extension.xml");
        self::assertFalse(isset($this->manifest()->updateservers));
    }

    /**
     * @dataProvider unsafeAddresses
     */
    public function testUnsafeAddressesAreRefused(string $address): void
    {
        self::assertSame(1, $this->build($address, 'https://example.com')[0]);
        self::assertSame(1, $this->build(self::SERVER, $address)[0]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeAddresses(): array
    {
        return [
            'not encrypted' => ['http://example.com/updates.xml'],
            'looks local'   => ['http://127.0.0.1.example.com/updates.xml'],
            'markup'        => ['https://example.com/<b>'],
            'no address'    => ['updates.xml'],
        ];
    }

    private function manifest(): SimpleXMLElement
    {
        $zip = new ZipArchive();
        self::assertTrue($zip->open("$this->directory/pkg_bootcraft-9.8.7.zip"));
        $xml = (string) $zip->getFromName('pkg_bootcraft.xml');
        $zip->close();

        return new SimpleXMLElement($xml);
    }

    /**
     * @return array{int, string}
     */
    private function build(string $server, string $downloads): array
    {
        exec(
            implode(' ', array_map('escapeshellarg', [
                PHP_BINARY, dirname(__DIR__, 2) . '/build/build.php', '--version=9.8.7', "--output=$this->directory",
                "--update-server=$server", "--downloads=$downloads",
            ])) . ' 2>&1',
            $output,
            $exitCode
        );

        return [$exitCode, implode("\n", $output)];
    }
}
