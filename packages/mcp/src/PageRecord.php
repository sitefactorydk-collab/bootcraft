<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp;

/**
 * A page as the CMS has stored it.
 */
final class PageRecord
{
    public const CHANGED = 'The page has changed since you read it. Read it again with get_page.';

    public const PUBLISHED = 'published';

    public const UNPUBLISHED = 'unpublished';

    public const TRASHED = 'trashed';

    /**
     * @param string      $content     The page as JSON.
     * @param string      $modified    Date and time in ISO 8601.
     * @param string      $url         Where visitors see the page, if it is published.
     * @param string      $editorUrl   Where the user can open it in the visual editor.
     * @param string|null $openedBy    Who has the page open in the editor.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $alias,
        public readonly string $description,
        public readonly string $language,
        public readonly string $status,
        public readonly string $content,
        public readonly string $modified,
        public readonly string $url,
        public readonly string $editorUrl,
        public readonly ?string $openedBy = null
    ) {
    }

    /**
     * Changes with everything that an assistant can change. It has to send back the one it has read, so that it cannot
     * overwrite what somebody else saved in the meantime.
     */
    public function revision(): string
    {
        return substr(hash('sha256', (string) json_encode(
            [$this->title, $this->alias, $this->description, $this->status, $this->content],
            JSON_INVALID_UTF8_SUBSTITUTE
        )), 0, 16);
    }
}
