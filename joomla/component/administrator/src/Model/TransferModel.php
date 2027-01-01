<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Model;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\Folder;
use RuntimeException;
use Sitefactory\Bootcraft\Administrator\Element\ElementRepository;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Helper\AssociationsHelper;
use Sitefactory\Bootcraft\Administrator\Table\PageTable;
use Sitefactory\Bootcraft\Administrator\Transfer\Export;
use Sitefactory\Bootcraft\Administrator\Transfer\ImportResult;
use Sitefactory\Bootcraft\Administrator\Transfer\MediaFiles;
use Sitefactory\Bootcraft\Elements\CustomElement;
use Sitefactory\Bootcraft\Elements\Design;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Mcp\Refused;
use Sitefactory\Bootcraft\Transfer\ArchiveReader;
use Sitefactory\Bootcraft\Transfer\ArchiveWriter;
use Sitefactory\Bootcraft\Transfer\DesignMerge;
use Sitefactory\Bootcraft\Transfer\InvalidArchive;
use Sitefactory\Bootcraft\Transfer\References;
use Sitefactory\Bootcraft\Transfer\TransferredPage;
use Sitefactory\Bootcraft\Transfer\TransferredSection;
use Throwable;

defined('_JEXEC') or die;

/**
 * Export and import of pages and saved sections, with their files.
 *
 * An import only adds things. It goes through the same models as everything else, so the same checks and permissions
 * apply. Everything is checked before the first thing is written.
 */
class TransferModel extends BaseDatabaseModel
{
    /** How a link to another page in the same file looks. Any CMS can recognise it in the list of pages. */
    private const PAGE_ADDRESS = 'index.php?option=com_bootcraft&view=page&id=';

    private const ROBOTS = ['index, follow', 'noindex, follow', 'index, nofollow', 'noindex, nofollow'];

    private const MAX_DESCRIPTION = 2000;

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    private ?MediaFiles $files = null;

    /**
     * Without this extension of PHP, neither export nor import works.
     */
    public static function isPossible(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    public function mayImport(): bool
    {
        return $this->may('core.create');
    }

    /**
     * Collects pages and sections with everything that they need.
     *
     * @param   int[]  $pageIds     The pages.
     * @param   int[]  $sectionIds  The saved sections.
     *
     * @throws  Refused
     */
    public function collect(array $pageIds, array $sectionIds): Export
    {
        $pages    = array_map($this->pageToExport(...), array_values(array_unique($pageIds)));
        $ids      = array_map(static fn (object $page): int => (int) $page->id, $pages);
        $groups   = $this->translationGroups($ids);
        $media    = [];
        $missing  = [];
        $links    = [];
        $types    = [];
        $used     = [References::COLOR => [], References::FONT => []];
        $mayRead  = $this->getCurrentUser()->authorise('core.manage', 'com_media');
        $elements = $this->component()->getElements();

        $take = function (string $address) use (&$media, &$missing, $mayRead): string {
            $parts = $this->files()->split($address);

            if ($parts === null) {
                // On another website, where the new website can load it, too.
                if (!self::isElsewhere($address)) {
                    $missing[$address] = $address;
                }

                return $address;
            }

            $path = $mayRead ? $this->files()->pathOf($parts[0]) : null;

            if ($path === null) {
                $missing[$parts[0]] = $parts[0];
            } else {
                $media[$parts[0]] = $path;
            }

            return implode('', $parts);
        };

        $change = function (string $kind, string $value) use ($take, $ids, &$links, &$used): string {
            if ($kind === References::COLOR || $kind === References::FONT) {
                $used[$kind][$value] = true;

                return $value;
            }

            if ($kind === References::MEDIA || $this->files()->split($value) !== null) {
                return $take($value);
            }

            [$id, $anchor] = self::pageInLink($value);

            if (in_array($id, $ids, true)) {
                return self::PAGE_ADDRESS . $id . $anchor;
            }

            if (!self::isElsewhere($value) && !str_starts_with($value, '#')) {
                $links[$value] = $value;
            }

            return $value;
        };

        $export = function (string $title, Page $page) use ($change, $elements, &$types): string {
            if ($page->unavailable() !== []) {
                throw new Refused(Text::sprintf(
                    'COM_BOOTCRAFT_TRANSFER_ERROR_UNAVAILABLE',
                    $title,
                    implode(', ', $page->unavailableTypes())
                ));
            }

            array_push($types, ...$page->types());

            return References::replace($page, $elements, $change);
        };

        $pages = array_map(fn (object $page): TransferredPage => new TransferredPage(
            $page->title,
            $export($page->title, $this->read($page->title, $page->content)),
            $page->alias,
            $page->language,
            mb_substr((string) $page->metadesc, 0, self::MAX_DESCRIPTION),
            (string) $page->robots,
            self::PAGE_ADDRESS . (int) $page->id,
            $groups[(int) $page->id] ?? null
        ), $pages);

        $sections = [];
        $titles   = $sectionIds !== [] && $this->library()->mayUse()
            ? array_column($this->library()->all(), 'title', 'id')
            : [];

        foreach (array_unique($sectionIds) as $id) {
            $title = $titles[$id] ?? throw new Refused(Text::_('COM_BOOTCRAFT_LIBRARY_ERROR_NOT_FOUND'));

            try {
                $sections[] = new TransferredSection($title, $export($title, $this->library()->read($id)));
            } catch (InvalidPage) {
                throw new Refused(Text::sprintf('COM_BOOTCRAFT_TRANSFER_ERROR_DAMAGED_PAGE', $title));
            }
        }

        return new Export(
            $pages,
            $sections,
            array_intersect_key(ElementRepository::approved($this->getDatabase()), array_flip($types)),
            $media,
            self::usedDesign($this->component()->getDesign(), $used),
            array_values($missing),
            array_values($links)
        );
    }

    /**
     * Writes a file for the browser to download. The caller deletes it.
     */
    public function write(Export $export): string
    {
        $file = tempnam($this->temporaryFolder(), 'bootcraft');

        if ($file === false) {
            throw new RuntimeException('The folder for temporary files cannot be used');
        }

        try {
            ArchiveWriter::write(
                $file,
                $export->pages,
                $export->sections,
                array_values($export->elements),
                $export->media,
                $export->design
            );
        } catch (Throwable $e) {
            unlink($file);

            throw $e;
        }

        return $file;
    }

    /**
     * @param   string  $file       The ZIP.
     * @param   bool    $keepsLook  See DesignMerge::of().
     *
     * @throws  InvalidArchive
     * @throws  Refused
     */
    public function import(string $file, bool $keepsLook): ImportResult
    {
        if (!$this->mayImport()) {
            throw new Refused(Text::_('COM_BOOTCRAFT_LIBRARY_ERROR_NOT_ALLOWED'));
        }

        $result  = new ImportResult();
        $archive = new ArchiveReader($file);

        if ($this->needsElements($archive, $result)) {
            return $result;
        }

        $merge    = $this->mergeDesign($archive->design, $keepsLook, $result);
        $pages    = array_map(
            fn (TransferredPage $page): Page => $this->check($page->title, $page->content),
            $archive->pages
        );
        $sections = array_map(
            fn (TransferredSection $section): Page => $this->check($section->title, $section->content, true),
            $archive->sections
        );
        $folder = $this->temporaryFolder() . '/bootcraft-' . bin2hex(random_bytes(8));
        $made   = [];
        $added  = [];

        if (!mkdir($folder, 0700)) {
            throw new RuntimeException('The folder for temporary files cannot be used');
        }

        try {
            $this->checkMedia($archive, "$folder/file");
            $media = $this->addMedia($archive, "$folder/file");

            // The pages come first without content, because links between them need their ids.
            foreach ($archive->pages as $page) {
                $made[] = $this->addPage($page, $result);
            }

            $addresses = [];

            foreach ($archive->pages as $i => $page) {
                $addresses[$page->address] = self::PAGE_ADDRESS . $made[$i];
            }

            unset($addresses['']);
            $change = fn (string $kind, string $value): string
                => $this->newReference($kind, $value, $media, $addresses, $merge, $result);
            $elements = $this->component()->getElements();

            foreach ($pages as $i => $page) {
                $model = $this->page();

                if (
                    !$model->saveContent(
                        $made[$i],
                        References::replace($page, $elements, $change),
                        $model->revisionOf($made[$i])
                    )
                ) {
                    throw new RuntimeException(strip_tags((string) $model->getError()));
                }

                $result->pages[$made[$i]] = $archive->pages[$i]->title;
            }

            $this->connectTranslations($archive->pages, $made);

            foreach ($sections as $i => $section) {
                $title = mb_substr($archive->sections[$i]->title, 0, 100);
                $added[] = $this->library()->add($title, References::replace($section, $elements, $change));
                $result->sections[] = $title;
            }

            $design = $this->design();

            if ($merge->design->revision() !== $this->component()->getDesign()->revision()) {
                $design->save($merge->design->toJson(), $design->describe()['revision']);
            }
        } catch (Throwable $e) {
            $this->undo($made, $added);

            throw $e;
        } finally {
            Folder::delete($folder);
        }

        return $result;
    }

    /**
     * Looks for elements that this website does not have. Those from the file become drafts, because somebody has to
     * approve them before pages can use them.
     */
    private function needsElements(ArchiveReader $archive, ImportResult $result): bool
    {
        $registry = $this->component()->getElements();
        $approved = ElementRepository::approved($this->getDatabase());
        $missing  = [];
        $needed   = [];

        foreach ([...$archive->pages, ...$archive->sections] as $item) {
            foreach (self::versions(json_decode($item->content, true, 64)['root'] ?? null) as $type => $version) {
                $needed[$type] = max($needed[$type] ?? 1, $version);
            }
        }

        foreach ($needed as $type => $version) {
            $ours   = $registry->get($type);
            $theirs = $archive->elements[$type] ?? null;

            if ($ours !== null && $ours->version >= $version) {
                if ($theirs !== null && ($approved[$type] ?? '') !== $theirs->toJson()) {
                    $result->different[] = $ours->title;
                }
            } elseif ($theirs !== null && $theirs->definition->version >= $version) {
                $missing[$type] = $theirs;
            } else {
                throw new Refused(Text::sprintf(
                    'COM_BOOTCRAFT_TRANSFER_ERROR_ADDON',
                    mb_substr($type, 0, 80)
                ));
            }
        }

        foreach ($missing as $type => $element) {
            $this->addDraft($type, $element);
            $result->drafts[] = $element->definition->title;
        }

        return $missing !== [];
    }

    private function addDraft(string $type, CustomElement $element): void
    {
        $elements = new ElementRepository($this->getDatabase(), $this->getCurrentUser());

        if (!$elements->may(ElementRepository::CREATE)) {
            throw new Refused(Text::sprintf(
                'COM_BOOTCRAFT_TRANSFER_ERROR_ELEMENT_NOT_ALLOWED',
                $element->definition->title
            ));
        }

        $record = $elements->get($type);

        if ($record?->draft === null) {
            $elements->saveDraft($element, $record?->revision());
        } elseif ($record->draft->toJson() !== $element->toJson()) {
            throw new Refused(Text::sprintf('COM_BOOTCRAFT_ELEMENT_HAS_DRAFT', $type));
        }
    }

    private function mergeDesign(Design $design, bool $keepsLook, ImportResult $result): DesignMerge
    {
        $mayAdd = $this->design()->mayChange();

        try {
            $merge = DesignMerge::of($this->component()->getDesign(), $design, $keepsLook, $mayAdd);
        } catch (InvalidPage) {
            throw new Refused(Text::_('COM_BOOTCRAFT_TRANSFER_ERROR_DESIGN_FULL'));
        }

        if ($mayAdd) {
            $result->design = $merge->added;
        } elseif ($keepsLook && $merge->added !== []) {
            throw new Refused(Text::sprintf(
                'COM_BOOTCRAFT_TRANSFER_ERROR_DESIGN_NOT_ALLOWED',
                implode(', ', $merge->added)
            ));
        } else {
            $result->lostDesign = $merge->added;
        }

        return $merge;
    }

    /**
     * The same checks as for a page that somebody saves in the editor.
     */
    private function check(string $title, string $content, bool $isSection = false): Page
    {
        try {
            $page = $this->component()->getPageReader()->read(
                $content,
                null,
                ComponentHelper::filterText(...),
                (bool) $this->may(PageModel::HTML)
            );
        } catch (InvalidPage $e) {
            $problem = PageModel::describeProblems($e->problems)[0]['message'];

            throw new Refused(Text::sprintf('COM_BOOTCRAFT_TRANSFER_ERROR_PAGE', $title, $problem));
        }

        if ($isSection && count($page->root) !== 1) {
            throw new Refused(Text::sprintf(
                'COM_BOOTCRAFT_TRANSFER_ERROR_PAGE',
                $title,
                Text::_('COM_BOOTCRAFT_LIBRARY_ERROR_ONE_SECTION')
            ));
        }

        return $page;
    }

    private function checkMedia(ArchiveReader $archive, string $file): void
    {
        $mayAdd = $this->getCurrentUser()->authorise('core.create', 'com_media');
        $limit  = (float) ComponentHelper::getParams('com_media')->get('upload_maxsize', 0) * 1024 * 1024;

        foreach ($archive->mediaAddresses() as $address) {
            $isTooLarge = $limit > 0 && $archive->sizeOf($address) > $limit;
            $fits       = MediaFiles::fitsIntoMemory($archive->sizeOf($address));

            if (!$isTooLarge) {
                $archive->extract($address, $file);

                // What is there already needs neither a permission nor memory.
                if (
                    $this->files()->isThere($address, $file)
                    || ($mayAdd && $fits && $this->files()->mayAdd($address, $file))
                ) {
                    continue;
                }
            }

            throw new Refused(Text::sprintf(match (true) {
                $isTooLarge => 'COM_BOOTCRAFT_TRANSFER_ERROR_FILE_TOO_LARGE',
                !$mayAdd    => 'COM_BOOTCRAFT_TRANSFER_ERROR_FILE_NOT_ALLOWED',
                !$fits      => 'COM_BOOTCRAFT_TRANSFER_ERROR_FILE_MEMORY',
                default     => 'COM_BOOTCRAFT_TRANSFER_ERROR_FILE',
            }, rawurldecode($address)));
        }
    }

    /**
     * @return array<string, string> Address in the file => address here.
     */
    private function addMedia(ArchiveReader $archive, string $file): array
    {
        $media = [];

        foreach ($archive->mediaAddresses() as $address) {
            $archive->extract($address, $file);
            $media[$address] = $this->files()->add($address, $file);
        }

        return $media;
    }

    private function addPage(TransferredPage $page, ImportResult $result): int
    {
        $language = $page->language;

        if ($language !== '*' && !isset(LanguageHelper::getContentLanguages([0, 1])[$language])) {
            $result->languages[$language] = $language;
            $language                     = '*';
        }

        /** @var PageTable $table */
        $table = $this->page()->getTable();
        $model = $this->page();

        $isSaved = $model->save([
            'id'        => 0,
            'title'     => $page->title,
            // The table makes one from the title if this one is used already.
            'alias'     => $table->isFree($page->alias, $language) ? $page->alias : '',
            'content'   => '',
            'published' => 0,
            'access'    => (int) Factory::getApplication()->get('access', 1),
            'language'  => $language,
            'metadesc'  => strip_tags($page->description),
            'robots'    => in_array($page->robots, self::ROBOTS, true) ? $page->robots : '',
        ]);

        if (!$isSaved) {
            throw new RuntimeException(strip_tags((string) $model->getError()));
        }

        return (int) $model->getState('page.id');
    }

    /**
     * @param   array<string, string>  $media  Address in the file => address here.
     * @param   array<string, string>  $pages  The same for pages.
     */
    private function newReference(
        string $kind,
        string $value,
        array $media,
        array $pages,
        DesignMerge $merge,
        ImportResult $result
    ): string {
        if ($kind === References::COLOR || $kind === References::FONT) {
            return $merge->idOf($kind, $value);
        }

        $length = strcspn($value, '?#');
        $file   = substr($value, 0, $length);

        if (isset($media[$file])) {
            return $media[$file] . substr($value, $length);
        }

        if (self::isElsewhere($value) || str_starts_with($value, '#')) {
            return $value;
        }

        if ($kind === References::MEDIA) {
            if ($this->files()->pathOf($file) === null) {
                $result->missing[$value] = $value;
            }

            return $value;
        }

        $page = strtok($value, '#');

        if (isset($pages[$page])) {
            return $pages[$page] . substr($value, strlen($page));
        }

        $result->links[$value] = $value;

        return $value;
    }

    /**
     * @param   TransferredPage[]  $pages  The pages in the file.
     * @param   int[]              $ids    What they became here.
     */
    private function connectTranslations(array $pages, array $ids): void
    {
        $groups = [];

        foreach ($pages as $i => $page) {
            if ($page->translation !== null && ($row = $this->pageRow($ids[$i])) !== null && $row->language !== '*') {
                $groups[$page->translation][$row->language] = $ids[$i];
            }
        }

        foreach (Associations::isEnabled() ? $groups : [] as $group) {
            if (count($group) > 1) {
                // Saving one of them connects all of them.
                $this->page()->save(['id' => reset($group), 'associations' => $group]);
            }
        }
    }

    /**
     * Leaves nothing behind if an import stops in the middle.
     *
     * @param   int[]  $pages     The pages that were made.
     * @param   int[]  $sections  The saved sections that were made.
     */
    private function undo(array $pages, array $sections): void
    {
        foreach ($sections as $id) {
            $this->library()->remove($id);
        }

        foreach ($pages as $id) {
            $this->page()->getTable()->delete($id);
        }

        $this->files()->undo();
    }

    /**
     * @param   int[]  $ids  The pages.
     *
     * @return  array<int, int>  Page => number of its group. Pages without a translation among them are left out.
     */
    private function translationGroups(array $ids): array
    {
        $groups = [];

        foreach (AssociationsHelper::ofPages($ids) as $id => $others) {
            $members = array_intersect([$id, ...array_values($others)], $ids);

            if (count($members) > 1) {
                $groups[$id] = min($members);
            }
        }

        return $groups;
    }

    /**
     * @throws Refused
     */
    private function pageToExport(int $id): object
    {
        $page = $this->pageRow($id) ?? throw new Refused(Text::_('COM_BOOTCRAFT_LIBRARY_ERROR_NOT_FOUND'));

        if (!$this->page()->canEdit($id)) {
            throw new Refused(Text::sprintf('COM_BOOTCRAFT_TRANSFER_ERROR_MAY_NOT_EXPORT', $page->title));
        }

        return $page;
    }

    private function pageRow(int $id): ?object
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'title', 'alias', 'content', 'language', 'metadesc', 'robots']))
            ->from($db->quoteName('#__bootcraft_pages'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject();
    }

    private function read(string $title, string $content): Page
    {
        try {
            return $this->component()->getPageReader()->readStored($content);
        } catch (InvalidPage) {
            throw new Refused(Text::sprintf('COM_BOOTCRAFT_TRANSFER_ERROR_DAMAGED_PAGE', $title));
        }
    }

    /**
     * @param   array<string, array<string, true>>  $used  The ids that are on the pages.
     */
    private static function usedDesign(Design $design, array $used): Design
    {
        $keep = static fn (array $entries, array $ids): array => array_values(array_filter(
            $entries,
            static fn (array $entry): bool => isset($ids[$entry['id']])
        ));

        return Design::fromJson(json_encode([
            'colors' => $keep($design->colors, $used[References::COLOR]),
            'fonts'  => $keep($design->fonts, $used[References::FONT]),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * The elements on a page that nobody has checked yet.
     *
     * @return array<string, int> Type => the highest version.
     */
    private static function versions(mixed $nodes): array
    {
        $found = [];

        foreach (is_array($nodes) ? $nodes : [] as $node) {
            if (!is_array($node) || !is_string($node['type'] ?? null) || !is_int($node['version'] ?? null)) {
                continue;
            }

            $below = self::versions($node['children'] ?? null);

            foreach ([$node['type'] => $node['version']] + $below as $type => $version) {
                $found[$type] = max($found[$type] ?? 1, $version, $below[$type] ?? 1);
            }
        }

        return $found;
    }

    /**
     * Whether an address has a scheme, or leads to another website in another way.
     */
    private static function isElsewhere(string $address): bool
    {
        return preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $address) === 1;
    }

    /**
     * @return array{int, string} The page that a link leads to, or 0, and the anchor behind it.
     */
    private static function pageInLink(string $link): array
    {
        if (!str_starts_with($link, 'index.php?')) {
            return [0, ''];
        }

        [$address, $anchor] = explode('#', $link, 2) + ['', ''];
        parse_str(substr($address, strlen('index.php?')), $query);

        // The id can have the alias behind it.
        $id = ($query['option'] ?? '') === 'com_bootcraft' && ($query['view'] ?? '') === 'page'
            && is_string($query['id'] ?? null) ? (int) $query['id'] : 0;

        return [$id, $anchor === '' ? '' : "#$anchor"];
    }

    private function temporaryFolder(): string
    {
        return rtrim((string) Factory::getApplication()->get('tmp_path', sys_get_temp_dir()), '/\\');
    }

    private function may(string $action): bool
    {
        return (bool) $this->getCurrentUser()->authorise($action, $this->option);
    }

    private function files(): MediaFiles
    {
        return $this->files ??= new MediaFiles(Factory::getApplication());
    }

    /**
     * A new one for each page, because it remembers the last one.
     */
    private function page(): PageModel
    {
        return $this->getMVCFactory()->createModel('Page', 'Administrator', ['ignore_request' => true]);
    }

    private function library(): LibraryModel
    {
        return $this->getMVCFactory()->createModel('Library', 'Administrator', ['ignore_request' => true]);
    }

    private function design(): DesignModel
    {
        return $this->getMVCFactory()->createModel('Design', 'Administrator', ['ignore_request' => true]);
    }

    private function component(): BootcraftComponent
    {
        return Factory::getApplication()->bootComponent('com_bootcraft');
    }
}
