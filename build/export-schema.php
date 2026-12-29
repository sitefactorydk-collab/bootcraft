<?php

/**
 * Writes the page format as JSON Schema, made from the element definitions.
 *
 * Usage: php build/export-schema.php [file]     The default file is dist/page.schema.json.
 *
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

use Sitefactory\SFPageBuilder\Elements\JsonSchema;
use Sitefactory\SFPageBuilder\Elements\Registry;

require __DIR__ . '/../vendor/autoload.php';

$file   = $argv[1] ?? __DIR__ . '/../dist/page.schema.json';
$schema = json_encode(
    (new JsonSchema(Registry::builtIn()))->page(),
    JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
);

if (!is_dir(dirname($file))) {
    mkdir(dirname($file), 0777, true);
}

if (file_put_contents($file, $schema . "\n") === false) {
    fwrite(STDERR, "Cannot write $file\n");
    exit(1);
}

echo 'Wrote ', realpath($file), PHP_EOL;
