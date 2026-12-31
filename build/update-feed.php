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
 * @param string $package  The finished ZIP. The checksum is that of exactly this file, so publish it unchanged.
 * @param string $download Where Joomla gets the ZIP.
 */
function updateFeed(string $package, string $download, string $name, string $version): string
{
    $document               = new DOMDocument('1.0', 'UTF-8');
    $document->formatOutput = true;
    $update                 = $document->appendChild($document->createElement('updates'))
        ->appendChild($document->createElement('update'));

    $add = static function (DOMNode $parent, string $tag, string $text = '', array $attributes = []) use ($document) {
        $element = $parent->appendChild($document->createElement($tag));
        $element->appendChild($document->createTextNode($text));

        foreach ($attributes as $key => $value) {
            $element->setAttribute($key, $value);
        }

        return $element;
    };

    $add($update, 'name', $name);
    $add($update, 'description', "$name $version");
    $add($update, 'element', 'pkg_bootcraft');
    $add($update, 'type', 'package');
    $add($update, 'client', 'site');
    $add($update, 'version', $version);
    $add($add($update, 'downloads'), 'downloadurl', $download, ['type' => 'full', 'format' => 'zip']);
    // There is no <tags> on purpose: by default, Joomla hides everything that is marked as a beta.
    $add($update, 'sha512', (string) hash_file('sha512', $package));
    $add($update, 'maintainer', 'Sitefactory.dk');
    $add($update, 'maintainerurl', 'https://www.sitefactory.dk');
    // Joomla 5.4 and all of 6. script.php in the package checks the lowest versions again.
    $add($update, 'targetplatform', '', ['name' => 'joomla', 'version' => '(5\.4|6\.)']);
    $add($update, 'php_minimum', '8.1');

    return (string) $document->saveXML();
}
