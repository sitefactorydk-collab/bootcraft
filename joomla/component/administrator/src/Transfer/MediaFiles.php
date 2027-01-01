<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Transfer;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Helper\MediaHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Media\Administrator\Exception\FileExistsException;
use Joomla\Component\Media\Administrator\Model\ApiModel;
use Joomla\Component\Media\Administrator\Provider\ProviderManagerHelperTrait;
use Joomla\Filesystem\File;
use RuntimeException;

defined('_JEXEC') or die;

/**
 * The files that pages use, in the folders of Joomla's media manager. Nothing outside of these folders can be read or
 * written here, and Joomla's own rules decide which files are allowed.
 */
final class MediaFiles
{
    use ProviderManagerHelperTrait;

    private const PROVIDER = 'local';

    /** The same settings and defaults as in Joomla's media manager. */
    private const TYPES = [
        'image_extensions' => 'bmp,gif,jpg,jpeg,png,webp,avif',
        'audio_extensions' => 'mp3,m4a,mp4a,ogg',
        'video_extensions' => 'mp4,mp4v,mpeg,mov,webm',
        'doc_extensions'   => 'doc,odg,odp,ods,odt,pdf,ppt,txt,xcf,xls,csv',
    ];

    /** Captions of videos. The media manager does not know them, but the element "Video" needs them. */
    private const CAPTIONS = 'vtt';

    /** For everything else that happens while a file is stored. */
    private const SPARE_MEMORY = 16 * 1024 * 1024;

    /** @var string[]|null */
    private ?array $folders = null;

    /** @var array{string, string, string}[] Adapter, folder and name of every file that was made. */
    private array $made = [];

    public function __construct(private readonly CMSApplicationInterface $app)
    {
    }

    /**
     * The address below the website, without what follows the name of the file, or null if it is not a file in the
     * media manager.
     *
     * @return array{string, string}|null The address, and what followed it, such as "#page=2".
     */
    public function split(string $address): ?array
    {
        foreach ([Uri::root(), Uri::root(true) . '/'] as $root) {
            if (str_starts_with($address, $root)) {
                $address = substr($address, strlen($root));
                break;
            }
        }

        $length = strcspn($address, '?#');
        $file   = substr($address, 0, $length);

        return $this->place($file) === null ? null : [$file, substr($address, $length)];
    }

    /**
     * Where a file is on the server, or null if there is none or if it must not be exported.
     *
     * @param string $address From split().
     */
    public function pathOf(string $address): ?string
    {
        $place = $this->place($address);

        if ($place === null || !$this->isAllowed($place[1])) {
            return null;
        }

        $folder = realpath(JPATH_ROOT . "/$place[0]");
        $path   = realpath(JPATH_ROOT . "/$place[0]/$place[1]");

        // A link could lead somewhere else.
        return $folder !== false && $path !== false && is_file($path) && is_readable($path)
            && str_starts_with($path, $folder . DIRECTORY_SEPARATOR) ? $path : null;
    }

    /**
     * Checks a file before anything is imported. If Joomla has a reason to refuse it, it has shown it to the user.
     */
    public function mayAdd(string $address, string $file): bool
    {
        if ($this->isThere($address, $file)) {
            return true;
        }

        [, $name] = $this->target($address);

        return $this->isAllowed($name) && (new MediaHelper())->canUpload([
            'name' => basename($name), 'size' => (int) filesize($file), 'tmp_name' => $file,
        ]);
    }

    /**
     * Joomla only takes the whole content of a file at once. If PHP runs out of memory, it stops in the middle, and
     * nothing can be cleaned up. So this has to be asked before.
     */
    public static function fitsIntoMemory(int $size): bool
    {
        $limit = trim((string) ini_get('memory_limit'));
        $bytes = (int) $limit * match (strtolower(substr($limit, -1))) {
            'g'     => 1024 ** 3,
            'm'     => 1024 ** 2,
            'k'     => 1024,
            default => 1,
        };

        return $bytes <= 0 || memory_get_usage(true) + $size + self::SPARE_MEMORY < $bytes;
    }

    /**
     * Puts a file into the media manager. The same file is not stored twice, and no other file is replaced.
     *
     * @return string Its address, which can be another one than before.
     */
    public function add(string $address, string $file): string
    {
        $existing = $this->existing($address, $file);

        if ($existing !== null) {
            return $existing;
        }

        [$root, $wanted] = $this->target($address);

        $folder = trim(dirname("/$wanted"), '/\\');
        $ending = '.' . strtolower(File::getExt($wanted));
        $base   = substr(basename($wanted), 0, -strlen($ending));

        for ($number = 1; $number <= 1000; $number++) {
            $name = $base . ($number === 1 ? '' : "-$number") . $ending;
            $path = JPATH_ROOT . "/$root/" . ($folder === '' ? '' : "$folder/") . $name;

            if (is_file($path)) {
                if (self::isSame($path, $file)) {
                    return self::address($root, $folder, $name);
                }

                continue;
            }

            if (!file_exists($path)) {
                return self::address($root, $folder, $this->create($root, $folder, $name, $file));
            }
        }

        throw new RuntimeException("There are too many files with the name $base$ending");
    }

    /**
     * Whether the website has exactly this file already, at the same address or where an import has put it.
     */
    public function isThere(string $address, string $file): bool
    {
        return $this->existing($address, $file) !== null;
    }

    /**
     * Deletes the files that were made, because the import did not work in the end.
     */
    public function undo(): void
    {
        foreach ($this->made as [$adapter, $folder, $name]) {
            $this->model()->delete($adapter, "/$folder/$name");
        }

        $this->made = [];
    }

    private function create(string $root, string $folder, string $name, string $file): string
    {
        $adapter = self::PROVIDER . "-$root";
        $model   = $this->model();
        $parent  = '';

        foreach ($folder === '' ? [] : explode('/', $folder) as $part) {
            if (!is_dir(JPATH_ROOT . "/$root$parent/$part")) {
                try {
                    $model->createFolder($adapter, $part, $parent === '' ? '/' : $parent, false);
                } catch (FileExistsException) {
                    // Somebody else was faster.
                }
            }

            $parent .= "/$part";
        }

        $data = (string) file_get_contents($file);
        $name = File::getExt($name) === self::CAPTIONS
            ? $this->getAdapter($adapter)->createFile($name, $parent === '' ? '/' : $parent, $data)
            : $model->createFile($adapter, $name, $parent === '' ? '/' : $parent, $data, false);

        if (!is_file(JPATH_ROOT . "/$root$parent/$name")) {
            throw new RuntimeException("$root$parent/$name could not be written");
        }

        $this->made[] = [$adapter, $folder, $name];

        return $name;
    }

    private function model(): ApiModel
    {
        // Joomla's model only accepts images if the address does not say something else.
        $this->app->getInput()->set('mediatypes', '0,1,2,3');

        return $this->app->bootComponent('com_media')->getMVCFactory()
            ->createModel('Api', 'Administrator', ['ignore_request' => true]);
    }

    /**
     * @return array{string, string}|null The folder of the media manager, and the path below it.
     */
    private function place(string $address): ?array
    {
        $path = rawurldecode($address);

        if (preg_match('~[\x00-\x1F\x7F\\\\]|(?:^|/)\.|//|/$|^/~', $path)) {
            return null;
        }

        foreach ($this->folders() as $folder) {
            if (str_starts_with($path, "$folder/")) {
                return [$folder, substr($path, strlen($folder) + 1)];
            }
        }

        return null;
    }

    /**
     * Where a file from another website goes: the same place if possible, with a name that Joomla accepts.
     *
     * @return array{string, string}
     */
    private function target(string $address): array
    {
        [$folder, $path] = $this->place($address) ?? [null, null];

        if ($folder === null) {
            $folder = $this->folders()[0] ?? throw new RuntimeException('The media manager has no folder');
            $path   = basename(rawurldecode($address));
        }

        $parts = [];

        foreach (explode('/', $path) as $part) {
            $safe    = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', File::makeSafe($part)), '.-');
            $parts[] = $safe === '' ? 'file' : $safe;
        }

        $name = array_pop($parts);

        // A name without any letter that Joomla knows, such as "写真.jpg".
        if (!str_contains($name, '.')) {
            $name = 'file.' . strtolower(File::getExt($path));
        }

        return [$folder, implode('/', [...$parts, $name])];
    }

    private function isAllowed(string $path): bool
    {
        $extension = strtolower(File::getExt($path));
        $params    = ComponentHelper::getParams('com_media');
        $allowed   = [self::CAPTIONS];

        foreach (self::TYPES as $setting => $default) {
            $types = explode(',', strtolower((string) $params->get($setting, $default)));
            array_push($allowed, ...array_map('trim', $types));
        }

        return $extension !== '' && in_array($extension, $allowed, true)
            && !in_array($extension, [...MediaHelper::EXECUTABLES, ...InputFilter::FORBIDDEN_FILE_EXTENSIONS], true);
    }

    private function existing(string $address, string $file): ?string
    {
        foreach ([$address, implode('/', $this->target($address))] as $place) {
            $path = $this->pathOf($place);

            if ($path !== null && self::isSame($path, $file)) {
                return $place;
            }
        }

        return null;
    }

    private static function isSame(string $one, string $other): bool
    {
        return filesize($one) === filesize($other) && hash_file('sha256', $one) === hash_file('sha256', $other);
    }

    /**
     * @return string[] The folders of the media manager, such as "images". The first is for everything without a place.
     */
    private function folders(): array
    {
        if ($this->folders === null) {
            $provider      = $this->getProviderManager()->getProviders()[self::PROVIDER] ?? null;
            $this->folders = array_values(array_filter(
                array_map(
                    static fn (object $adapter): string => trim($adapter->getAdapterName(), '/'),
                    $provider?->getAdapters() ?? []
                ),
                static fn (string $folder): bool => $folder !== '' && is_dir(JPATH_ROOT . "/$folder")
            ));
            // "images/press" has to come before "images", and "images" before "files".
            usort($this->folders, static fn (string $a, string $b): int
                => [substr_count($b, '/'), $b === 'images'] <=> [substr_count($a, '/'), $a === 'images']);
        }

        return $this->folders;
    }

    private static function address(string $root, string $folder, string $name): string
    {
        $path = $root . ($folder === '' ? '' : "/$folder") . "/$name";

        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
