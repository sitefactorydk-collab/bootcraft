<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp;

/**
 * The pages of the CMS, as one user may use them. Every method checks the permissions of that user, and saving checks
 * the content exactly as it does for the visual editor.
 */
interface PageStore
{
    /**
     * Pages that the user may see in the page list, newest change first.
     *
     * @param string|null $status One of the PageRecord constants, or null for all that are not in the trash.
     *
     * @return array{total: int, pages: list<array{id: int, title: string, status: string, modified: string}>}
     */
    public function find(string $search, ?string $status, int $limit, int $offset): array;

    /**
     * @throws Refused If the page does not exist or the user may not edit it.
     */
    public function get(int $id): PageRecord;

    /**
     * Creates an unpublished page.
     *
     * @param array{title: string, alias?: string, description?: string, language?: string} $settings
     *
     * @throws Refused
     */
    public function create(array $settings, string $content): PageRecord;

    /**
     * @param array{title?: string, alias?: string, description?: string} $settings Only what changes.
     * @param string|null                                                 $content  Null leaves it as it is.
     * @param string                                                      $revision PageRecord::revision() of what the
     *                                                                              assistant has read. If the page is
     *                                                                              another one when it is saved,
     *                                                                              nothing may be saved.
     *
     * @throws Refused
     */
    public function update(int $id, array $settings, ?string $content, string $revision): PageRecord;

    /**
     * @throws Refused
     */
    public function setPublished(int $id, bool $published): PageRecord;
}
