<?php

/**
 * Tests updating through Joomla itself: it finds the new version, checks the ZIP and installs it.
 *
 * install-cycle.sh runs this. It has installed a package whose update server is <site address>/updates/updates.xml, and
 * has put that file and the ZIP of a newer version there.
 *
 * php tests/joomla/updates.php <site directory> <site address> <administrator password> <new version>
 *
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

const UPDATE_VIEW = 'administrator/index.php?option=com_installer&view=update';

function installed(): string
{
    $record = value("SELECT manifest_cache FROM #__extensions WHERE element = 'pkg_sfpagebuilder'");

    return json_decode((string) $record, true)['version'] ?? '';
}

/**
 * Presses "Check for Updates", and gives the number of the update that Joomla has found.
 */
function findUpdate(Browser $browser): int
{
    $browser->post(UPDATE_VIEW, ['task' => 'update.find', $browser->token(UPDATE_VIEW) => 1]);

    return (int) value("SELECT update_id FROM #__updates WHERE element = 'pkg_sfpagebuilder' AND extension_id > 0");
}

function install(Browser $browser, int $update): string
{
    return $browser->post(
        UPDATE_VIEW,
        ['task' => 'update.update', 'cid' => [$update], 'boxchecked' => 1, $browser->token(UPDATE_VIEW) => 1]
    );
}

[$directory, $address, $password] = site($argv);
$new   = $argv[4];
$old   = installed();
$feed  = "$directory/updates/updates.xml";
$right = (string) file_get_contents($feed);
$admin = new Browser($address);
$admin->logIn('admin', $password);

echo "Update server\n";
check('Joomla knows the address', value(
    "SELECT s.location FROM #__update_sites s JOIN #__update_sites_extensions USING (update_site_id)"
        . " JOIN #__extensions e USING (extension_id) WHERE e.element = 'pkg_sfpagebuilder' AND s.enabled = 1"
) === "$address/updates/updates.xml");

file_put_contents($feed, preg_replace('~(<sha512>)[0-9a-f]{8}~', '${1}00000000', $right));
$update = findUpdate($admin);
check('Joomla finds the new version', $update > 0);
check('the list shows it', has($admin->get(UPDATE_VIEW), $new));
$html = install($admin, $update);
check('a ZIP that was changed is refused', installed() === $old, messages($html));

file_put_contents($feed, $right);
$html = install($admin, findUpdate($admin));
check('Joomla installs the new version', installed() === $new, messages($html));
check('Joomla does not warn about the checksum', stripos(messages($html), 'checksum') === false);
check('after that, there is nothing to update', findUpdate($admin) === 0);

check('', true);
