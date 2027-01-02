<?php

/**
 * Builds the installable Joomla package.
 *
 * The editor must be compiled first: npm ci && npm run build
 *
 * Usage: php build/build.php [--version=X.Y.Z] [--output=directory] [--update-server=address] [--downloads=address]
 *                            [--stable=X.Y.Z:checksum]
 *
 * It also builds the example add-ons in examples/joomla, each as a ZIP of its own with the version in its manifest.
 *
 * The version and display name come from project.json and replace the {{VERSION}} and
 * {{DISPLAY_NAME}} markers in the XML, INI and JSON files. --version is for testing updates.
 *
 * If project.json has an "updateServer", it also writes the file that must be published at that address.
 * "downloads" is the folder that will hold the ZIP. The options for both are for tests.
 * "none" builds a package without an update server.
 *
 * A beta is only offered to people who ask for betas. So the file then also names the last version for everybody, which
 * is "stable" in project.json, or --stable=X.Y.Z:checksum for tests.
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/update-feed.php';

const ROOT = __DIR__ . '/..';

/**
 * Lists the files below a directory, relative to it and in a fixed order. Hidden files are left out.
 *
 * @return string[]
 */
function listFiles(string $directory): array
{
    $files    = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));

        if (!preg_match('#(^|/)\.#', $path)) {
            $files[] = $path;
        }
    }

    sort($files);

    return $files;
}

/**
 * The code shared by every CMS, as it goes into the component.
 *
 * @return array<string, string> Path in the ZIP => file to add.
 */
function sharedFiles(): array
{
    $files = [];

    $folders = [
        'elements/definitions', 'elements/resources', 'elements/src', 'elements/starters', 'elements/templates',
        'mcp/resources', 'mcp/src', 'renderer/src', 'transfer/src',
    ];

    foreach ($folders as $folder) {
        foreach (listFiles(ROOT . "/packages/$folder") as $path) {
            $files["administrator/packages/$folder/$path"] = ROOT . "/packages/$folder/$path";
        }
    }

    return $files;
}

/**
 * Adds the line that stops Joomla's files from being opened directly. Joomla's directory of extensions asks for it in
 * every PHP file. In packages/ it is missing, because that code knows no CMS. The numbers of the lines stay the same.
 */
function withGuard(string $code): string
{
    $guarded = preg_replace('/^(namespace [\w\\\\]+;)$/m', "$1 defined('_JEXEC') or die;", $code, 1, $count);

    if ($count !== 1) {
        throw new RuntimeException('A shared PHP file has no namespace');
    }

    return (string) $guarded;
}

/**
 * The compiled editor, and the CSS and JavaScript of our own elements.
 *
 * @return array<string, string> Path in the ZIP => file to add.
 */
function editorFiles(): array
{
    $files = [];

    $paths = [
        'js/editor.min.js', 'js/element-preview.min.js', 'js/article.min.js', 'css/editor.min.css', 'licenses.txt',
    ];

    foreach (listFiles(ROOT . '/packages/elements/assets') as $file) {
        $name    = pathinfo($file, PATHINFO_FILENAME);
        $paths[] = str_ends_with($file, '.ts') ? "js/$name.js" : "css/$name.css";
    }

    foreach ($paths as $path) {
        $file = ROOT . "/dist/media/$path";

        if (!is_file($file)) {
            throw new RuntimeException('The editor is not compiled yet. Run: npm ci && npm run build');
        }

        $files["media/$path"] = $file;
    }

    return $files;
}

/**
 * Zips a source directory together with the licence and any extra files.
 *
 * @param array<string, string> $markers Marker => value, replaced in XML, INI and JSON files.
 * @param array<string, string> $extra   Path in the ZIP => file to add.
 */
function createZip(string $target, string $source, array $markers, array $extra = []): void
{
    $zip = new ZipArchive();

    if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Cannot create $target");
    }

    foreach (listFiles($source) as $path) {
        $content = file_get_contents("$source/$path");

        if ($content === false) {
            throw new RuntimeException("Cannot read $source/$path");
        }

        if (preg_match('/\.(xml|ini|json)$/', $path)) {
            // Values must be safe in both formats, so project.json may not contain markup or quotes.
            $content = strtr($content, $markers);
        }

        $zip->addFromString($path, $content);
    }

    foreach ($extra + ['LICENSE' => ROOT . '/LICENSE'] as $path => $file) {
        if (str_starts_with($path, 'administrator/packages/') && str_ends_with($path, '.php')) {
            $zip->addFromString($path, withGuard((string) file_get_contents($file)));
        } else {
            $zip->addFile($file, $path);
        }
    }

    if (!$zip->close()) {
        throw new RuntimeException("Cannot write $target");
    }
}

try {
    $options = getopt('', ['version:', 'output:', 'update-server:', 'downloads:', 'stable:']);
    $project = json_decode((string) file_get_contents(ROOT . '/project.json'), true, 8, JSON_THROW_ON_ERROR);
    $version = $options['version'] ?? $project['version'];
    $output  = $options['output'] ?? ROOT . '/dist';
    $updates = $options['update-server'] ?? $project['updateServer'];
    // PHP cannot tell an empty option from a missing one.
    $updates = $updates === 'none' ? '' : $updates;
    $folder  = $options['downloads'] ?? $project['downloads'];
    $stable  = $project['stable'] ?? null;

    if (isset($options['stable'])) {
        $stable = array_combine(['version', 'sha512'], explode(':', $options['stable'], 2) + [1 => '']);
    }

    if (!preg_match('/^\d+\.\d+\.\d+(-(alpha|beta|rc)\d*)?$/D', $version)) {
        throw new RuntimeException("Invalid version: $version");
    }

    if ($project['displayName'] === '' || preg_match('/["<>&\\\\]/', $project['displayName'])) {
        throw new RuntimeException('displayName is empty or contains a character that is not allowed');
    }

    $address = str_replace('{version}', $version, $folder);

    if ($updates !== '' && (!isUpdateAddress($updates) || !isUpdateAddress($address))) {
        throw new RuntimeException('updateServer and downloads must be addresses with https');
    }

    if (!is_dir($output) && !mkdir($output, 0777, true)) {
        throw new RuntimeException("Cannot create $output");
    }

    $markers   = [
        '{{VERSION}}'        => $version,
        '{{DISPLAY_NAME}}'   => $project['displayName'],
        '{{UPDATE_SERVERS}}' => updateServers($updates),
    ];
    $component = "$output/com_bootcraft.zip";
    $package   = "$output/pkg_bootcraft-$version.zip";

    createZip($component, ROOT . '/joomla/component', $markers, sharedFiles() + editorFiles());
    $parts = ['packages/com_bootcraft.zip' => $component];

    foreach (['finder', 'system', 'webservices'] as $group) {
        $plugin                    = "plg_{$group}_bootcraft.zip";
        $parts["packages/$plugin"] = "$output/$plugin";
        createZip("$output/$plugin", ROOT . "/joomla/plugins/$group/bootcraft", $markers);
    }

    $parts['packages/mod_bootcraft.zip'] = "$output/mod_bootcraft.zip";
    createZip("$output/mod_bootcraft.zip", ROOT . '/joomla/modules/mod_bootcraft', $markers);

    createZip($package, ROOT . '/joomla/package', $markers, $parts);

    // Only the package is meant to be installed.
    array_map('unlink', $parts);

    echo 'Built ', basename($package), ' in ', realpath($output), PHP_EOL;

    // An older file would announce another ZIP.
    foreach (glob("$output/*.xml") ?: [] as $old) {
        unlink($old);
    }

    if ($updates !== '') {
        $feed = basename((string) parse_url($updates, PHP_URL_PATH));
        file_put_contents("$output/$feed", updateFeed($package, $folder, $project['displayName'], $version, $stable));

        echo "Built $feed for $updates", PHP_EOL;
    }

    foreach (glob(ROOT . '/examples/joomla/plg_*', GLOB_ONLYDIR) ?: [] as $source) {
        $name     = basename($source);
        $manifest = simplexml_load_file($source . '/' . substr((string) strrchr($name, '_'), 1) . '.xml');
        $example  = "$name-$manifest->version.zip";
        createZip("$output/$example", $source, []);

        echo "Built $example", PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Build failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
