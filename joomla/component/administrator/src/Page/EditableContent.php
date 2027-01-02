<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Page;

use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Page;

defined('_JEXEC') or die;

/**
 * Something whose content is made in the editor: a page, an article, a module, a header or a footer. The models
 * implement it, so that the editor works in the same way with all of them.
 */
interface EditableContent
{
    public function canEdit(int $id): bool;

    /**
     * Who else is working on it now. While somebody is, nobody else can open or save it.
     */
    public function reservedBy(int $id): ?Conflict;

    /**
     * What is stored now, as JSON. Empty if there is nothing yet.
     */
    public function contentOf(int $id): string;

    /**
     * Changes whenever somebody saves something else.
     */
    public function revisionOf(int $id): string;

    /**
     * Saves the content if nobody else has changed it since the revision that the user has seen. Otherwise,
     * getConflict() says who has.
     */
    public function saveContent(int $id, string $content, string $seen): bool;

    /**
     * What was saved last by this model, and its revision. Somebody else may have saved something newer since.
     *
     * @return  array{content: string, revision: string}
     */
    public function getSaved(): array;

    public function getConflict(): ?Conflict;

    /**
     * @return  list<array{path: string, message: string}>  Not escaped.
     */
    public function getProblems(): array;

    /**
     * @throws InvalidPage
     */
    public function readContent(string $content): Page;
}
