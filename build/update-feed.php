<?php

/**
 * The file that tells Joomla about a new version ("update server").
 *
 * build.php uses it. See docs/decisions/0018-update-server.md.
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

/**
 * An address that Joomla may load updates from. Only https, except on the same computer for tests.
 */
function isUpdateAddress(string $address): bool
{
    return filter_var($address, FILTER_VALIDATE_URL) !== false
        && preg_match('~^(?:https://|http://127\.0\.0\.1(?::\d+)?/)[^\s"\'<>]+$~D', $address) === 1;
}

/**
 * The entry in the manifest of the package. Joomla remembers the address when it installs the package.
 */
function updateServers(string $address): string
{
    if ($address === '') {
        return '';
    }

    return sprintf(
        '<updateservers><server type="extension" priority="2" name="Sitefactory.dk">%s</server></updateservers>',
        htmlspecialchars($address, ENT_XML1 | ENT_QUOTES)
    );
}

/**
 * How Joomla marks a version. By default, it offers only those without a mark or with "stable".
 *
 * @return string|null Null for a version that everybody gets.
 */
function stabilityTag(string $version): ?string
{
    return preg_match('/-(alpha|beta|rc)\d*$/D', $version, $match) ? $match[1] : null;
}

/**
 * @param string $package  The finished ZIP. The checksum is that of exactly this file, so publish it unchanged.
 * @param string $folder   The address where Joomla gets the ZIP.
 * @param array{version: string, sha512: string}|null $stable For a beta: the last version that everybody gets. It
 *                         stays in the file, so that nobody has to wait for the next one.
 */
function updateFeed(string $package, string $folder, string $name, string $version, ?array $stable = null): string
{
    $document               = new DOMDocument('1.0', 'UTF-8');
    $document->formatOutput = true;
    $updates                = $document->appendChild($document->createElement('updates'));
    $versions               = [$version => (string) hash_file('sha512', $package)];

    if (stabilityTag($version) !== null) {
        if (!preg_match('/^\d+\.\d+\.\d+$/D', $stable['version'] ?? '') || strlen($stable['sha512'] ?? '') !== 128) {
            throw new RuntimeException('A beta needs the last stable version in project.json. See decision 0018.');
        }

        if (version_compare($stable['version'], $version, '>=')) {
            throw new RuntimeException("$version is older than the last stable version");
        }

        $versions[$stable['version']] = $stable['sha512'];
    }

    foreach ($versions as $number => $checksum) {
        addUpdate($document, $updates, [
            'name' => $name, 'version' => (string) $number, 'sha512' => $checksum,
            'url'  => rtrim(str_replace('{version}', (string) $number, $folder), '/') . "/pkg_bootcraft-$number.zip",
        ]);
    }

    return (string) $document->saveXML();
}

/**
 * @param array{name: string, version: string, sha512: string, url: string} $entry
 */
function addUpdate(DOMDocument $document, DOMNode $updates, array $entry): void
{
    $update = $updates->appendChild($document->createElement('update'));

    $add = static function (DOMNode $parent, string $tag, string $text = '', array $attributes = []) use ($document) {
        $element = $parent->appendChild($document->createElement($tag));
        $element->appendChild($document->createTextNode($text));

        foreach ($attributes as $key => $value) {
            $element->setAttribute($key, $value);
        }

        return $element;
    };

    $add($update, 'name', $entry['name']);
    $add($update, 'description', "$entry[name] $entry[version]");
    $add($update, 'element', 'pkg_bootcraft');
    $add($update, 'type', 'package');
    $add($update, 'client', 'site');
    $add($update, 'version', $entry['version']);
    $add($add($update, 'downloads'), 'downloadurl', $entry['url'], ['type' => 'full', 'format' => 'zip']);
    $add($add($update, 'tags'), 'tag', stabilityTag($entry['version']) ?? 'stable');
    $add($update, 'sha512', $entry['sha512']);
    $add($update, 'maintainer', 'Sitefactory.dk');
    $add($update, 'maintainerurl', 'https://www.sitefactory.dk');
    // Joomla 5.4 and all of 6. script.php in the package checks the lowest versions again.
    $add($update, 'targetplatform', '', ['name' => 'joomla', 'version' => '(5\.4|6\.)']);
    $add($update, 'php_minimum', '8.1');
}
