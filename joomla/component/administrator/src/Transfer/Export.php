<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Transfer;

use Sitefactory\Bootcraft\Elements\Design;
use Sitefactory\Bootcraft\Transfer\TransferredPage;
use Sitefactory\Bootcraft\Transfer\TransferredSection;

defined('_JEXEC') or die;

/**
 * Everything that goes into a file, and what people should know before they download it.
 */
final class Export
{
    /**
     * @param TransferredPage[]     $pages
     * @param TransferredSection[]  $sections
     * @param array<string, string> $elements Type => element as JSON.
     * @param array<string, string> $media    Address => file on the server.
     * @param string[]              $missing  Addresses of files on this website that are not included.
     * @param string[]              $links    Links to other places on this website.
     */
    public function __construct(
        public readonly array $pages,
        public readonly array $sections,
        public readonly array $elements,
        public readonly array $media,
        public readonly Design $design,
        public readonly array $missing,
        public readonly array $links
    ) {
    }

    public function mediaSize(): int
    {
        return (int) array_sum(array_map(filesize(...), $this->media));
    }
}
