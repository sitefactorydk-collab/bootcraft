<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

/**
 * Where a form of the CMS is sent, and what the CMS calls its fields. Nothing in it is escaped.
 */
final class SiteForm
{
    /**
     * @param string                $action Where it is sent.
     * @param bool                  $isPost Whether it changes something. Otherwise, the fields are in the address.
     * @param array<string, string> $fields Our name of a field, such as "query" => that of the CMS. A field that is
     *                                      missing is not offered.
     * @param array<string, string> $hidden What is always sent with it.
     */
    public function __construct(
        public readonly string $action,
        public readonly bool $isPost,
        public readonly array $fields = [],
        public readonly array $hidden = []
    ) {
    }

    /**
     * For the editor, which makes the same HTML for the preview.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'action' => $this->action,
            'isPost' => $this->isPost,
            // PHP would write an empty object as a list.
            'fields' => (object) $this->fields,
            'hidden' => (object) $this->hidden,
        ];
    }
}
