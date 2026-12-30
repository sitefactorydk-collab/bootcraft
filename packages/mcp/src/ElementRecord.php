<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp;

use Sitefactory\SFPageBuilder\Elements\CustomElement;

/**
 * An element that was made on the website. Pages use what a user has approved. A draft is a new element, or a change
 * that waits for approval.
 */
final class ElementRecord
{
    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const CHANGED = 'approved, with a change that waits for approval';

    /**
     * @param string $modified  Date and time in ISO 8601.
     * @param int    $pages     On how many pages the element is.
     * @param string $reviewUrl Where a user can look at it and approve it.
     */
    public function __construct(
        public readonly string $type,
        public readonly ?CustomElement $approved,
        public readonly ?CustomElement $draft,
        public readonly string $modified,
        public readonly int $pages,
        public readonly string $reviewUrl
    ) {
    }

    /**
     * The newest version, whether it is approved or not.
     */
    public function newest(): CustomElement
    {
        $newest = $this->draft ?? $this->approved;
        assert($newest !== null);

        return $newest;
    }

    public function status(): string
    {
        return match (null) {
            $this->draft    => self::APPROVED,
            $this->approved => self::DRAFT,
            default         => self::CHANGED,
        };
    }

    /**
     * Changes with everything about the element. Whoever changes or approves it must send back the one that they have
     * seen, so that nobody overwrites or approves something else.
     */
    public function revision(): string
    {
        return substr(hash('sha256', $this->approved?->toJson() . "\n" . $this->draft?->toJson()), 0, 32);
    }

    /**
     * Whether an element brings JavaScript that nobody has approved yet.
     */
    public static function hasNewScript(CustomElement $element, ?CustomElement $approved): bool
    {
        return $element->script !== '' && $element->script !== $approved?->script;
    }
}
