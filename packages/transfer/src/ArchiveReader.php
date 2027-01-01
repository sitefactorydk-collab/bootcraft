<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Transfer;

use JsonException;
use Sitefactory\Bootcraft\Elements\CustomElement;
use Sitefactory\Bootcraft\Elements\Design;
use Sitefactory\Bootcraft\Elements\InvalidDefinition;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\MediaUrl;
use Sitefactory\Bootcraft\Elements\Shape;
use ZipArchive;

/**
 * Reads a file from ArchiveWriter. It can come from anybody, so nothing in it is trusted:
 *
 * - The ZIP is never unpacked. Only entries with the names that ArchiveWriter gives are read, one at a time.
 * - Everything must be listed, and everything that is listed must be there. All sizes have a limit.
 * - The content of pages and the files themselves are only handed on. PageReader and the CMS have to check them.
 */
final class ArchiveReader
{
    private const MAX_ENTRIES = 5000;

    private const MAX_MANIFEST = 5_000_000;

    /** The same as in PageReader. */
    private const MAX_PAGE = 5_000_000;

    private const MAX_ELEMENT = 1_000_000;

    /** All pages, sections and elements together. They are in the memory at the same time. */
    private const MAX_TEXT = 50_000_000;

    /** Everything together, after unpacking. A small ZIP can hold files that would fill the server. */
    private const MAX_TOTAL = 2_000_000_000;

    private const NAMES = [
        'pages'    => '~^pages/[1-9][0-9]{0,3}\.json$~D',
        'sections' => '~^sections/[1-9][0-9]{0,3}\.json$~D',
        'elements' => '~^elements/[1-9][0-9]{0,3}\.json$~D',
        'media'    => '~^media/[1-9][0-9]{0,3}-[A-Za-z0-9_-][A-Za-z0-9._-]{0,99}$~D',
    ];

    private const TITLE = 255;

    /** @var TransferredPage[] */
    public readonly array $pages;

    /** @var TransferredSection[] */
    public readonly array $sections;

    /** @var array<string, CustomElement> Type => element. */
    public readonly array $elements;

    public readonly Design $design;

    /** @var array<string, string> Address on the pages => name in the ZIP. */
    private readonly array $media;

    /** @var array<string, int> Name in the ZIP => size. */
    private array $sizes = [];

    private int $text = 0;

    /**
     * @throws InvalidArchive
     */
    public function __construct(private readonly string $file)
    {
        $zip = $this->open();

        try {
            $this->readNames($zip);

            $manifest = $this->manifest($zip);
            $listed   = [ArchiveWriter::MANIFEST => true];
            $entries  = [];

            foreach (array_keys(self::NAMES) as $kind) {
                $entries[$kind] = $this->entries($manifest[$kind], $kind, $listed);
            }

            if (array_diff_key($this->sizes, $listed) !== []) {
                throw self::damaged('There are files in it that are not listed');
            }

            $this->pages    = array_map(
                fn (array $page): TransferredPage => $this->page($zip, $page),
                $entries['pages']
            );
            $this->sections = array_map(fn (array $section): TransferredSection => new TransferredSection(
                self::text($section, 'title', self::TITLE),
                $this->read($zip, $section['file'], self::MAX_PAGE)
            ), $entries['sections']);
            $this->elements = $this->elementsOf($zip, $entries['elements']);
            $this->media    = self::addresses($entries['media']);
            $this->design   = self::design($manifest['design']);
        } finally {
            $zip->close();
        }

        if ($this->pages === [] && $this->sections === []) {
            throw self::damaged('There is no page and no section in it');
        }
    }

    /**
     * @return string[] The addresses of all files, as they are on the pages.
     */
    public function mediaAddresses(): array
    {
        return array_map('strval', array_keys($this->media));
    }

    public function sizeOf(string $address): int
    {
        return $this->sizes[$this->media[$address]];
    }

    /**
     * Writes one of the files to a place that the caller chooses.
     *
     * @throws InvalidArchive
     */
    public function extract(string $address, string $target): void
    {
        $zip = $this->open();

        try {
            $name   = $this->media[$address];
            $source = $zip->getStream($name);
            $output = fopen($target, 'wb');
            $size   = $this->sizes[$name];

            if ($source === false || $output === false) {
                throw self::damaged("$name cannot be read");
            }

            // The size in the ZIP may be wrong. One byte more is enough to notice.
            $written = @stream_copy_to_stream($source, $output, $size + 1);
            fclose($source);
            fclose($output);

            if ($written !== $size) {
                throw self::damaged("$name has another size than the file says");
            }
        } finally {
            $zip->close();
        }
    }

    private function open(): ZipArchive
    {
        $zip = new ZipArchive();

        if ($zip->open($this->file, ZipArchive::RDONLY) !== true) {
            throw new InvalidArchive(InvalidArchive::NOT_AN_EXPORT, 'This is not a ZIP file');
        }

        return $zip;
    }

    private function readNames(ZipArchive $zip): void
    {
        if ($zip->locateName(ArchiveWriter::MANIFEST) === false) {
            throw new InvalidArchive(InvalidArchive::NOT_AN_EXPORT, 'It has no ' . ArchiveWriter::MANIFEST);
        }

        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new InvalidArchive(InvalidArchive::TOO_LARGE, 'More than ' . self::MAX_ENTRIES . ' files');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            $name  = $entry['name'] ?? '';

            if (isset($this->sizes[$name])) {
                throw self::damaged("$name is in it twice");
            }

            // Programs that pack ZIP files add entries for folders.
            if (preg_match('~^(?:' . implode('|', array_keys(self::NAMES)) . ')/$~D', $name)) {
                continue;
            }

            $this->sizes[$name] = (int) $entry['size'];
        }

        if (array_sum($this->sizes) > self::MAX_TOTAL) {
            throw new InvalidArchive(InvalidArchive::TOO_LARGE, 'All files together are too large');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(ZipArchive $zip): array
    {
        $data = self::decode($this->read($zip, ArchiveWriter::MANIFEST, self::MAX_MANIFEST), ArchiveWriter::MANIFEST);

        if (!is_array($data) || ($data['format'] ?? null) !== ArchiveWriter::FORMAT) {
            throw new InvalidArchive(InvalidArchive::NOT_AN_EXPORT, 'It was not made with the page builder');
        }

        if (!is_int($data['formatVersion'] ?? null) || $data['formatVersion'] < 1) {
            throw self::damaged('formatVersion must be a whole number');
        }

        if ($data['formatVersion'] > ArchiveWriter::VERSION) {
            throw new InvalidArchive(InvalidArchive::TOO_NEW, 'It has version ' . $data['formatVersion']);
        }

        $keys = ['format', 'formatVersion', 'design', ...array_keys(self::NAMES)];
        self::checkKeys($data, $keys, ArchiveWriter::MANIFEST);

        return $data;
    }

    /**
     * @param array<string, true> $listed Names that were listed so far.
     *
     * @return list<array<string, mixed>>
     */
    private function entries(mixed $entries, string $kind, array &$listed): array
    {
        if (!Shape::isList($entries)) {
            throw self::damaged("$kind must be a list");
        }

        $keys = match ($kind) {
            'pages'    => [
                'file', 'title', 'alias', 'language', 'description', 'robots', 'address', 'translation',
            ],
            'sections' => ['file', 'title'],
            'elements' => ['file'],
            'media'    => ['file', 'address'],
        };

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                throw self::damaged("$kind has an entry that is not an object");
            }

            self::checkKeys($entry, $keys, $kind);
            $name = $entry['file'];

            if (!is_string($name) || !preg_match(self::NAMES[$kind], $name)) {
                throw self::damaged("$kind has a file with a name that is not allowed");
            }

            if (isset($listed[$name]) || !isset($this->sizes[$name])) {
                throw self::damaged("$name is listed twice, or it is missing");
            }

            $listed[$name] = true;
        }

        return $entries;
    }

    /**
     * @param array<string, mixed> $page
     */
    private function page(ZipArchive $zip, array $page): TransferredPage
    {
        if ($page['translation'] !== null && !is_int($page['translation'])) {
            throw self::damaged('translation must be a whole number or null');
        }

        $language = self::text($page, 'language', 20);

        if (!preg_match('/^(?:\*|[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*)$/D', $language)) {
            throw self::damaged('language must be * or a language such as da-DK');
        }

        return new TransferredPage(
            self::text($page, 'title', self::TITLE),
            $this->read($zip, $page['file'], self::MAX_PAGE),
            self::text($page, 'alias', 400, true),
            $language,
            self::text($page, 'description', 2000, true),
            self::text($page, 'robots', 50, true),
            self::text($page, 'address', 2000, true),
            $page['translation']
        );
    }

    /**
     * @param list<array<string, mixed>> $entries
     *
     * @return array<string, CustomElement>
     */
    private function elementsOf(ZipArchive $zip, array $entries): array
    {
        $elements = [];

        foreach ($entries as $entry) {
            try {
                $element = CustomElement::fromJson($this->read($zip, $entry['file'], self::MAX_ELEMENT));
            } catch (InvalidDefinition $e) {
                throw self::damaged("{$entry['file']}: {$e->getMessage()}");
            }

            if (isset($elements[$element->definition->type])) {
                throw self::damaged("{$element->definition->type} is in it twice");
            }

            $elements[$element->definition->type] = $element;
        }

        return $elements;
    }

    /**
     * @param list<array<string, mixed>> $entries
     *
     * @return array<string, string>
     */
    private static function addresses(array $entries): array
    {
        $media = [];

        foreach ($entries as $entry) {
            $address = self::text($entry, 'address', 2000);

            if (isset($media[$address]) || !MediaUrl::isSafe($address, true)) {
                throw self::damaged('media has an address twice, or one that is not allowed');
            }

            $media[$address] = $entry['file'];
        }

        return $media;
    }

    private static function design(mixed $data): Design
    {
        try {
            return Design::fromJson(json_encode($data, JSON_THROW_ON_ERROR));
        } catch (InvalidPage | JsonException $e) {
            throw self::damaged("design: {$e->getMessage()}");
        }
    }

    private function read(ZipArchive $zip, string $name, int $limit): string
    {
        $size       = $this->sizes[$name] ?? 0;
        $this->text += $size;

        if ($size > $limit || $this->text > self::MAX_TEXT) {
            throw new InvalidArchive(InvalidArchive::TOO_LARGE, "$name is too large");
        }

        $stream = $zip->getStream($name);
        // The size in the ZIP may be wrong.
        $text   = $stream === false ? false : @stream_get_contents($stream, $size + 1);

        if ($text === false || strlen($text) !== $size) {
            throw self::damaged("$name cannot be read");
        }

        return $text;
    }

    private static function decode(string $json, string $name): mixed
    {
        try {
            return json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw self::damaged("$name: {$e->getMessage()}");
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param string[]             $keys
     */
    private static function checkKeys(array $data, array $keys, string $where): void
    {
        $found = array_map('strval', array_keys($data));

        if (array_diff($keys, $found) !== [] || array_diff($found, $keys) !== []) {
            throw self::damaged("$where must have exactly these keys: " . implode(', ', $keys));
        }
    }

    /**
     * @param array<string, mixed> $entry
     */
    private static function text(array $entry, string $key, int $length, bool $mayBeEmpty = false): string
    {
        $text = $entry[$key];

        if (!is_string($text) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) {
            throw self::damaged("$key must be a text");
        }

        if (mb_strlen($text) > $length || (!$mayBeEmpty && trim($text) === '')) {
            throw self::damaged("$key must have 1 to $length characters");
        }

        return $text;
    }

    private static function damaged(string $detail): InvalidArchive
    {
        return new InvalidArchive(InvalidArchive::DAMAGED, $detail);
    }
}
