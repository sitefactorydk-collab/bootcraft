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
 * The elements that were made on the website, as one user may use them. Every method checks the permissions of that
 * user. Only a person can approve an element, so there is no method for it here.
 */
interface ElementStore
{
    /**
     * @return list<ElementRecord>
     *
     * @throws Refused
     */
    public function all(): array;

    /**
     * @throws Refused
     */
    public function get(string $type): ?ElementRecord;

    /**
     * Saves a new element or a change as a draft. Pages do not use it yet.
     *
     * @param string|null $revision Of the record that the change was made from. Null for a new element.
     *
     * @throws Refused Also if the element has a new script and the user may not use JavaScript.
     */
    public function saveDraft(CustomElement $element, ?string $revision): ElementRecord;

    /**
     * @throws Refused
     */
    public function removeDraft(string $type, string $revision): void;
}
