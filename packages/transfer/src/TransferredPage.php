<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Transfer;

/**
 * A page on its way from one website to another.
 */
final class TransferredPage
{
    /**
     * @param string   $content     The page as JSON.
     * @param string   $address     How links on the pages of the same file reach this one. Empty if none can.
     * @param int|null $translation Pages with the same number are translations of each other.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $content,
        public readonly string $alias = '',
        public readonly string $language = '*',
        public readonly string $description = '',
        public readonly string $robots = '',
        public readonly string $address = '',
        public readonly ?int $translation = null
    ) {
    }
}
