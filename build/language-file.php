<?php

/**
 * Writes the texts of elements, styles, icons and page templates into the English language file, so that translators
 * find everything in one place. They are defined in packages/elements. Run it after every change there:
 *
 * composer texts
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

use Sitefactory\Bootcraft\Administrator\Helper\ElementText;
use Sitefactory\Bootcraft\Elements\EditorSchema;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Elements\Templates;

const LANGUAGE_FILE = __DIR__ . '/../joomla/component/administrator/language/en-GB/com_bootcraft.ini';

/** Everything below this line is written by this script. */
const LANGUAGE_MARKER = '; Elements, styles, icons and page templates. Written by "composer texts".';

/**
 * @return array<string, string> Key => English text, in alphabetical order.
 */
function textsOfElements(): array
{
    defined('_JEXEC') || define('_JEXEC', 1);
    require_once __DIR__ . '/../joomla/component/administrator/src/Helper/ElementText.php';

    $texts = [];
    $add   = static function (string $key, string $text) use (&$texts): void {
        if (isset($texts[$key])) {
            throw new RuntimeException("Two texts have the key $key");
        }

        $texts[$key] = $text;
    };

    $schema = new EditorSchema(
        Registry::builtIn(),
        static function (string $path, string $english) use ($add): string {
            $add(ElementText::key($path), $english);

            return $english;
        }
    );
    $schema->toArray();

    foreach (Templates::all() as $name => $template) {
        $key = 'COM_BOOTCRAFT_TEMPLATE_' . strtoupper(str_replace('-', '_', $name));
        $add("{$key}_TITLE", $template['title']);
        $add("{$key}_DESCRIPTION", $template['description']);
    }

    ksort($texts);

    return $texts;
}

/**
 * The language file as it should be. The part above the marker is written by hand and stays as it is.
 */
function languageFile(): string
{
    $own = strstr((string) file_get_contents(LANGUAGE_FILE), LANGUAGE_MARKER, true)
        ?: throw new RuntimeException('The language file has no marker');

    $lines = [];

    foreach (textsOfElements() as $key => $text) {
        $lines[] = sprintf('%s="%s"', $key, str_replace('"', '\\"', $text));
    }

    return $own . LANGUAGE_MARKER . "\n\n" . implode("\n", $lines) . "\n";
}

// Also used by the tests.
if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    require __DIR__ . '/../vendor/autoload.php';
    file_put_contents(LANGUAGE_FILE, languageFile());
    echo 'Wrote ', count(textsOfElements()), ' texts', PHP_EOL;
}
