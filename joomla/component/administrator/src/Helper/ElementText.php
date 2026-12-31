<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Administrator\Helper;

defined('_JEXEC') or die;

/**
 * Texts in element definitions are English. Language files translate them.
 */
final class ElementText
{
    /**
     * "heading.settings.level.title" becomes COM_BOOTCRAFT_ELEMENT_HEADING_SETTINGS_LEVEL_TITLE.
     */
    public static function key(string $path): string
    {
        $words = preg_replace(['/(?<=[a-z0-9])(?=[A-Z])/', '/[^A-Za-z0-9]+/'], '_', $path);

        return 'COM_BOOTCRAFT_ELEMENT_' . strtoupper((string) $words);
    }
}
