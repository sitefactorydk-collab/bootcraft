<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Transfer;

use RuntimeException;
use Sitefactory\Bootcraft\Elements\Design;
use ZipArchive;

/**
 * Writes pages, sections and everything they need into one ZIP file. docs/export-format.md describes it.
 */
final class ArchiveWriter
{
    public const MANIFEST = 'bootcraft.json';

    public const FORMAT = 'bootcraft-export';

    public const VERSION = 1;

    /**
     * @param string                $file     Where to write. What is there is replaced.
     * @param TransferredPage[]     $pages
     * @param TransferredSection[]  $sections
     * @param string[]              $elements Elements that were made on the website, as JSON.
     * @param array<string, string> $media    Address on the pages => the file.
     * @param Design                $design   The global colours and fonts that are used.
     */
    public static function write(
        string $file,
        array $pages,
        array $sections,
        array $elements,
        array $media,
        Design $design
    ): void {
        $zip = new ZipArchive();

        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The ZIP file cannot be written');
        }

        $manifest = [
            'format' => self::FORMAT, 'formatVersion' => self::VERSION,
            'pages'  => [], 'sections' => [], 'elements' => [], 'media' => [], 'design' => $design->toArray(),
        ];

        foreach (array_values($pages) as $i => $page) {
            $name = 'pages/' . ($i + 1) . '.json';
            $zip->addFromString($name, $page->content);
            $manifest['pages'][] = [
                'file'        => $name,
                'title'       => $page->title,
                'alias'       => $page->alias,
                'language'    => $page->language,
                'description' => $page->description,
                'robots'      => $page->robots,
                'address'     => $page->address,
                'translation' => $page->translation,
            ];
        }

        foreach (array_values($sections) as $i => $section) {
            $name = 'sections/' . ($i + 1) . '.json';
            $zip->addFromString($name, $section->content);
            $manifest['sections'][] = ['file' => $name, 'title' => $section->title];
        }

        foreach (array_values($elements) as $i => $element) {
            $name = 'elements/' . ($i + 1) . '.json';
            $zip->addFromString($name, $element);
            $manifest['elements'][] = ['file' => $name];
        }

        $number = 0;

        foreach ($media as $address => $path) {
            $number++;
            $name = "media/$number-" . self::safeName((string) $address);

            if (!$zip->addFile($path, $name)) {
                throw new RuntimeException("$path cannot be read");
            }

            // Images and videos are compressed already.
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
            $manifest['media'][] = ['file' => $name, 'address' => (string) $address];
        }

        $zip->addFromString(self::MANIFEST, json_encode(
            $manifest,
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ));

        if (!$zip->close()) {
            throw new RuntimeException('The ZIP file cannot be written');
        }
    }

    /**
     * Only for people who look into the ZIP. The real name is in the address.
     */
    private static function safeName(string $address): string
    {
        $name = rawurldecode(basename((string) parse_url($address, PHP_URL_PATH)));
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $name), '.-');

        return $name === '' ? 'file' : substr($name, -80);
    }
}
