<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Mcp;

use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Mcp\PageRecord;
use Sitefactory\SFPageBuilder\Mcp\PageStore;
use Sitefactory\SFPageBuilder\Mcp\Refused;

/**
 * Pages that exist only during a test. Saving checks the content as every CMS must.
 */
final class MemoryPages implements PageStore
{
    /** @var array<int, PageRecord> */
    public array $records = [];

    public bool $mayUseHtml = false;

    public function __construct(private readonly Registry $registry)
    {
    }

    public function put(int $id, string $content, string $status = 'unpublished', ?string $openedBy = null): PageRecord
    {
        return $this->records[$id] = new PageRecord(
            $id,
            "Page $id",
            "page-$id",
            '',
            '*',
            $status,
            $content,
            '2026-12-29T12:00:00+00:00',
            "https://example.com/page-$id",
            "https://example.com/edit/$id",
            $openedBy
        );
    }

    public function find(string $search, ?string $status, int $limit, int $offset): array
    {
        $found = array_filter(
            $this->records,
            static fn (PageRecord $page): bool => ($status === null || $page->status === $status)
                && ($search === '' || str_contains($page->title, $search))
        );

        return ['total' => count($found), 'pages' => array_map(
            static fn (PageRecord $page): array => [
                'id' => $page->id, 'title' => $page->title, 'status' => $page->status, 'modified' => $page->modified,
            ],
            array_slice(array_values($found), $offset, $limit)
        )];
    }

    public function get(int $id): PageRecord
    {
        return $this->records[$id] ?? throw new Refused("There is no page $id");
    }

    public function create(array $settings, string $content): PageRecord
    {
        return $this->save(count($this->records) + 1, $settings + ['alias' => 'new'], $content, 'unpublished');
    }

    public function update(int $id, array $settings, ?string $content, string $revision): PageRecord
    {
        $page = $this->get($id);

        if ($page->revision() !== $revision) {
            throw new Refused(PageRecord::CHANGED);
        }

        return $this->save($id, $settings + [
            'title' => $page->title, 'alias' => $page->alias, 'description' => $page->description,
            'language' => $page->language,
        ], $content ?? $page->content, $page->status);
    }

    public function setPublished(int $id, bool $published): PageRecord
    {
        return $this->put($id, $this->get($id)->content, $published ? 'published' : 'unpublished');
    }

    /**
     * @param array<string, string> $settings
     */
    private function save(int $id, array $settings, string $content, string $status): PageRecord
    {
        $reader = new PageReader($this->registry);
        $before = isset($this->records[$id]) ? $reader->readStored($this->records[$id]->content) : null;
        $stored = $reader->read($content, $before, null, $this->mayUseHtml)->toJson();

        return $this->records[$id] = new PageRecord(
            $id,
            $settings['title'],
            $settings['alias'],
            $settings['description'] ?? '',
            $settings['language'] ?? '*',
            $status,
            $stored,
            '2026-12-29T13:00:00+00:00',
            "https://example.com/page-$id",
            "https://example.com/edit/$id"
        );
    }
}
