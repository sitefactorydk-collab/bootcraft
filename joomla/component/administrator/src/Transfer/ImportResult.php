<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Transfer;

defined('_JEXEC') or die;

/**
 * What an import has done.
 */
final class ImportResult
{
    /** @var array<int, string> Id => title of the new pages. */
    public array $pages = [];

    /** @var string[] Titles of the new saved sections. */
    public array $sections = [];

    /** @var string[] Names of the new global colours and fonts. */
    public array $design = [];

    /** @var string[] Names of colours and fonts that the elements have lost. */
    public array $lostDesign = [];

    /** @var string[] Files that are on the pages, but neither in the file nor on this website. */
    public array $missing = [];

    /** @var string[] Links that lead to places on the original website. */
    public array $links = [];

    /** @var string[] Languages that this website does not have. */
    public array $languages = [];

    /** @var string[] Elements that are different on this website. */
    public array $different = [];

    /** @var string[] Elements that have to be approved first. If there are any, nothing else was imported. */
    public array $drafts = [];
}
