<?php

/**
 * Adds German and Danish to a test site, so that the texts of Bootcraft can be seen in them. The texts of Joomla itself
 * stay English, because its language packages come from other servers.
 *
 * Usage: php tests/joomla/languages.php <folder of the site>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require $argv[1] . '/configuration.php';

$config   = new JConfig();
$database = new mysqli($config->host, $config->user, $config->password, $config->db);
$insert   = $database->prepare(
    "INSERT INTO {$config->dbprefix}extensions
        (name, type, element, folder, client_id, enabled, access, protected, locked, manifest_cache, params,
         custom_data)
     VALUES (?, 'language', ?, '', ?, 1, 1, 0, 0, ?, '{}', '')"
);

foreach (['de-DE' => 'Deutsch', 'da-DK' => 'Dansk'] as $tag => $name) {
    foreach (['language', 'administrator/language'] as $client => $folder) {
        $source = "$argv[1]/$folder/en-GB";
        $target = "$argv[1]/$folder/$tag";

        if (!is_dir($target)) {
            mkdir($target);
        }

        foreach (['langmetadata.xml', 'install.xml', 'localise.php', 'joomla.ini', 'lib_joomla.ini'] as $file) {
            if (is_file("$source/$file")) {
                $content = (string) file_get_contents("$source/$file");
                file_put_contents(
                    "$target/$file",
                    str_replace(
                        ['en-GB', 'En_GB', 'English (en-GB)', 'English (United Kingdom)'],
                        [$tag, ucfirst(strtr($tag, '-', '_')), $name, $name],
                        $content
                    )
                );
            }
        }

        $cache = json_encode(['name' => $name, 'version' => '1.0.0'], JSON_THROW_ON_ERROR);
        $insert->execute([$name, $tag, $client, $cache]);
    }
}
