<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Page;

defined('_JEXEC') or die;

/**
 * Why a page was not saved: somebody else has saved it in the meantime, or is working on it now.
 */
final class Conflict
{
    /**
     * @param   string  $by      Name of the other person. Empty if the account does not exist any more.
     * @param   string  $date    When that person has saved or opened the page, in ISO 8601.
     * @param   bool    $isOpen  Whether that person is working on it now. Then nobody else can save.
     */
    public function __construct(
        public readonly string $by,
        public readonly string $date,
        public readonly bool $isOpen
    ) {
    }
}
