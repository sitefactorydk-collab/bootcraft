<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Transfer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\Design;
use Sitefactory\Bootcraft\Transfer\ArchiveReader;
use Sitefactory\Bootcraft\Transfer\ArchiveWriter;
use Sitefactory\Bootcraft\Transfer\InvalidArchive;
use Sitefactory\Bootcraft\Transfer\TransferredPage;
use Sitefactory\Bootcraft\Transfer\TransferredSection;
use ZipArchive;

final class ArchiveTest extends TestCase
{
    private const PAGE = '{"schemaVersion":2,"root":[]}';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/bootcraft-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("$this->directory/*") ?: []);
        rmdir($this->directory);
    }

    public function testEverythingComesBack(): void
    {
        file_put_contents("$this->directory/photo", 'PHOTO');
        $design = Design::fromJson('{"colors":[{"id":"brand","title":"Brand","value":"#0b6b61"}],"fonts":[]}');
        $page   = new TransferredPage(
            'Æble & <b>',
            self::PAGE,
            'aeble',
            'da-DK',
            'About',
            'noindex, follow',
            'p?id=5',
            1
        );
        ArchiveWriter::write(
            $this->zip(),
            [$page],
            [new TransferredSection('Hero', self::PAGE)],
            [],
            ['images/my%20æ photo.jpg' => "$this->directory/photo"],
            $design
        );

        // An address with a space is not allowed on a page, so the reader refuses it.
        self::assertSame(InvalidArchive::DAMAGED, $this->reasonFor());

        ArchiveWriter::write($this->zip(), [$page], [new TransferredSection('Hero', self::PAGE)], [], [
            'images/my%20æ.jpg' => "$this->directory/photo",
        ], $design);
        $archive = new ArchiveReader($this->zip());

        self::assertEquals([$page], $archive->pages);
        self::assertEquals([new TransferredSection('Hero', self::PAGE)], $archive->sections);
        self::assertSame($design->toArray(), $archive->design->toArray());
        self::assertSame(['images/my%20æ.jpg'], $archive->mediaAddresses());
        self::assertSame(5, $archive->sizeOf('images/my%20æ.jpg'));

        $archive->extract('images/my%20æ.jpg', "$this->directory/copy");
        self::assertSame('PHOTO', file_get_contents("$this->directory/copy"));
    }

    public function testFoldersThatOtherProgramsAddAreFine(): void
    {
        $this->pack(files: ['pages/' => '']);

        self::assertCount(1, (new ArchiveReader($this->zip()))->pages);
    }

    /**
     * @param array<string, mixed>  $manifest
     * @param array<string, string> $files
     */
    #[DataProvider('unsafeFiles')]
    public function testUnsafeFilesAreRefused(string $reason, array $manifest = [], array $files = []): void
    {
        $this->pack($manifest, $files);

        self::assertSame($reason, $this->reasonFor());
    }

    /**
     * @return array<string, mixed[]>
     */
    public static function unsafeFiles(): array
    {
        $damaged = InvalidArchive::DAMAGED;
        $page    = self::entry();
        $media   = static fn (string $file, string $address = 'images/a.jpg'): array => [
            ['media' => [['file' => $file, 'address' => $address]]], [$file => 'x'],
        ];

        return [
            'a path that leads out of the folder'  => [$damaged, ...$media('media/../../evil.php')],
            'an absolute path'                     => [$damaged, ...$media('/etc/evil')],
            'a path with backslashes'              => [$damaged, ...$media('media\\..\\evil.php')],
            'a hidden file'                        => [$damaged, ...$media('media/1-.htaccess')],
            'an address on another website'        => [$damaged, ...$media('media/1-a.jpg', 'https://a.example/a.jpg')],
            'an address with a script'             => [$damaged, ...$media('media/1-a.jpg', 'javascript:alert(1)')],
            'a file that is not listed'            => [$damaged, [], ['shell.php' => '<?php']],
            'a listed file that is missing'        => [
                $damaged, ['media' => [['file' => 'media/1-a.jpg', 'address' => 'images/a.jpg']]],
            ],
            'a file that is listed twice'          => [$damaged, ['pages' => [$page, $page]]],
            'a page with unknown keys'             => [$damaged, ['pages' => [$page + ['published' => 1]]]],
            'a page without a title'               => [$damaged, ['pages' => [['title' => ' '] + $page]]],
            'a title that is a list'               => [$damaged, ['pages' => [['title' => ['a']] + $page]]],
            'a title with control characters'      => [$damaged, ['pages' => [['title' => "a\0b"] + $page]]],
            'a language with markup'               => [$damaged, ['pages' => [['language' => '<script>'] + $page]]],
            'an unknown key'                       => [$damaged, ['config' => []]],
            'a list that is an object'             => [$damaged, ['sections' => ['a' => []]]],
            'a colour with CSS'                    => [$damaged, ['design' => ['fonts' => [], 'colors' => [
                ['id' => 'a', 'title' => 'A', 'value' => '#fff;}body{display:none'],
            ]]]],
            'an element with PHP'                  => [
                $damaged, ['elements' => [['file' => 'elements/1.json']]], ['elements/1.json' => '{"php":"<?php"}'],
            ],
            'no page and no section'               => [$damaged, ['pages' => []], ['pages/1.json' => null]],
            'a newer version'                      => [InvalidArchive::TOO_NEW, ['formatVersion' => 2]],
            'a version that is a text'             => [$damaged, ['formatVersion' => '1']],
            'another kind of file'                 => [InvalidArchive::NOT_AN_EXPORT, ['format' => 'something']],
            'a ZIP without our list'               => [
                InvalidArchive::NOT_AN_EXPORT, [], ['bootcraft.json' => null, 'readme.txt' => 'Hello'],
            ],
            'a list that is not JSON'              => [$damaged, [], ['bootcraft.json' => '{']],
            'a page that is too large'             => [
                InvalidArchive::TOO_LARGE, [], ['pages/1.json' => str_repeat(' ', 5_000_001)],
            ],
        ];
    }

    public function testAFileThatIsNotAZipIsRefused(): void
    {
        file_put_contents($this->zip(), '<?php echo 1;');

        self::assertSame(InvalidArchive::NOT_AN_EXPORT, $this->reasonFor());
    }

    public function testManyLargePagesAreRefusedBeforeTheyFillTheMemory(): void
    {
        $pages = [];
        $files = [];

        for ($i = 1; $i <= 11; $i++) {
            $pages[]                  = ['file' => "pages/$i.json"] + self::entry();
            $files["pages/$i.json"] = str_repeat(' ', 4_900_000);
        }

        $this->pack(['pages' => $pages], $files);

        self::assertSame(InvalidArchive::TOO_LARGE, $this->reasonFor());
    }

    public function testASizeThatIsNotTrueIsNoticed(): void
    {
        $this->pack(['media' => [['file' => 'media/1-a.jpg', 'address' => 'images/a.jpg']]], [
            'media/1-a.jpg' => str_repeat('A', 100_000),
        ]);
        // The size before compression, in the list at the end of the ZIP and in front of the file.
        $zip = (string) file_get_contents($this->zip());
        file_put_contents($this->zip(), str_replace(pack('V', 100_000), pack('V', 10), $zip, $count));
        self::assertSame(2, $count);

        $this->expectException(InvalidArchive::class);
        $archive = new ArchiveReader($this->zip());
        $archive->extract('images/a.jpg', "$this->directory/copy");
    }

    private function zip(): string
    {
        return "$this->directory/export.zip";
    }

    /**
     * @return array<string, mixed>
     */
    private static function entry(): array
    {
        return [
            'file' => 'pages/1.json', 'title' => 'Page', 'alias' => 'page', 'language' => '*', 'description' => '',
            'robots' => '', 'address' => '', 'translation' => null,
        ];
    }

    /**
     * @param array<string, mixed>       $manifest What is different from a correct one.
     * @param array<string, string|null> $files    Name => content, or null to leave it out.
     */
    private function pack(array $manifest = [], array $files = []): void
    {
        $files += ['pages/1.json' => self::PAGE, 'bootcraft.json' => json_encode($manifest + [
            'format' => 'bootcraft-export', 'formatVersion' => 1, 'pages' => [self::entry()], 'sections' => [],
            'elements' => [], 'media' => [], 'design' => ['colors' => [], 'fonts' => []],
        ], JSON_THROW_ON_ERROR)];

        $zip = new ZipArchive();
        $zip->open($this->zip(), ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach (array_filter($files, static fn (?string $content): bool => $content !== null) as $name => $content) {
            str_ends_with($name, '/') ? $zip->addEmptyDir($name) : $zip->addFromString($name, $content);
        }

        $zip->close();
    }

    private function reasonFor(): string
    {
        try {
            new ArchiveReader($this->zip());
        } catch (InvalidArchive $e) {
            return $e->reason;
        }

        return 'nothing';
    }
}
