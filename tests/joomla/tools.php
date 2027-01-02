<?php

/**
 * Tests the elements for searching and logging in: what visitors get, that the forms work, and that what Joomla does
 * not offer is left out. associations.php tests the language switcher.
 *
 * install-cycle.sh runs this after parts.php. By hand, on a test site only:
 * php tests/joomla/tools.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

/**
 * One form of the page: where it is sent, and its fields with their values.
 *
 * @return array{action: string, method: string, fields: array<string, string>}
 */
function formIn(string $html, string $class): array
{
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR);
    $xpath = new DOMXPath($document);
    $form  = $xpath->query("//form[contains(concat(' ', @class, ' '), ' $class ')]")->item(0);

    if (!$form instanceof DOMElement) {
        return ['action' => '', 'method' => '', 'fields' => []];
    }

    $fields = [];

    foreach ($xpath->query('.//input', $form) as $input) {
        $fields[$input->getAttribute('name')] = $input->getAttribute('value');
    }

    return [
        'action' => ltrim($form->getAttribute('action'), '/'),
        'method' => $form->getAttribute('method'),
        'fields' => $fields,
    ];
}

function setUsersOption(string $name, string $value): void
{
    sql("UPDATE #__extensions SET params = JSON_SET(params, ?, ?) WHERE element = 'com_users'", ["$.$name", $value]);
    clearCache();
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);

save($admin, 0, ['title' => 'Tools', 'alias' => 'tools', 'content' => page(
    element('q1', 'search', ['placeholder' => 'What?']),
    element('g1', 'languages'),
    element('u1', 'login')
)]);
$page = newest();
$view = "index.php?option=com_bootcraft&view=page&id=$page";
$html = $visitor->get($view);

echo "Search\n";
$form = formIn($html, 'bootcraft-search');
check('visitors see a search field with a name', has($html, 'placeholder="What?"', '>Search</label>'), $html);
check('its files are loaded', has($html, 'com_bootcraft/css/search'));
check('it is sent as an address', $form['method'] === 'get' && $form['action'] !== ''
    && array_key_exists('q', $form['fields']), json_encode($form));
$found = $visitor->get($form['action'] . '?' . http_build_query(['q' => 'nothing-has-this'] + $form['fields']));
check('it leads to Smart Search with the word', $visitor->status === 200
    && has($found, 'com-finder', 'nothing-has-this'), (string) $visitor->status);
sql("UPDATE #__extensions SET enabled = 0 WHERE element = 'com_finder' AND type = 'component'");
clearCache();
$without = $visitor->get($view);
check('without Smart Search, there is no field', $visitor->status === 200 && !has($without, 'bootcraft-search"'));
sql("UPDATE #__extensions SET enabled = 1 WHERE element = 'com_finder' AND type = 'component'");
clearCache();

echo "Languages\n";
check('with one language, there is no switcher', !has($html, 'bootcraft-languages'));

echo "Login\n";
$form = formIn($html, 'bootcraft-login-form');
check('guests see the fields with their names', has($html, '>Username</label>', '>Password</label>', 'Remember me'));
check('the script of the menu is there once', substr_count($html, 'com_bootcraft/js/menu.js') === 1);
check('and the one that keeps the form working', has($html, 'keepalive'));
check('there are links for what people have forgotten', has($html, 'Forgot your password?', 'Forgot your username?'));
check('but none for a new account', !has($html, 'Create an account'));
setUsersOption('allowUserRegistration', '1');
check('unless the website allows it', has($visitor->get($view), 'Create an account'));
setUsersOption('allowUserRegistration', '0');
$return = (string) base64_decode($form['fields']['return'] ?? '');
check('the answer leads back to this page', str_starts_with($return, "$address/")
    && has($visitor->get(substr($return, strlen($address) + 1)), 'placeholder="What?"'), $return);
$html = $visitor->post($form['action'], ['username' => 'admin', 'password' => 'wrong'] + $form['fields']);
check('a wrong password is refused', has($html, 'do not match') && !has($visitor->get($view), 'login-user'));
$fields = formIn($visitor->get($view), 'bootcraft-login-form')['fields'];
unset($fields['remember']);
$token = array_search('1', $fields, true);
$html  = $visitor->post($form['action'], ['username' => 'admin', 'password' => $password]
    + array_diff_key($fields, [$token => 1]));
check('the form token is needed', !has($visitor->get($view), 'login-user'));
$html = $visitor->post($form['action'], ['username' => 'admin', 'password' => $password] + $fields);
check('the right one is accepted, on the same page', $visitor->status === 200
    && has($html, 'bootcraft-login-user', '>Admin</span>', 'Log out'), $html);
check('the fields are gone', !has($html, 'bootcraft-login-form'));
$form = formIn($html, 'bootcraft-login-user');
$html = $visitor->post($form['action'], $form['fields']);
check('the button logs out again, on the same page', $visitor->status === 200
    && has($html, 'bootcraft-login-form') && !has($html, 'login-user'));

echo "Cache\n";
// Joomla puts the form token of each visitor into pages from its cache.
sql("UPDATE #__extensions SET enabled = 1 WHERE type = 'plugin' AND folder = 'system' AND element = 'cache'");
clearCache();
$first  = formIn((new Browser($address))->get("$view&cached=1"), 'bootcraft-login-form')['fields'];
$second = new Browser($address);
$second->get('index.php');
$form   = formIn($second->get("$view&cached=1"), 'bootcraft-login-form');
unset($form['fields']['remember']);
$html   = $second->post($form['action'], ['username' => 'admin', 'password' => $password] + $form['fields']);
check('logging in works from a page in the cache', has($html, 'bootcraft-login-user')
    && array_search('1', $first, true) !== array_search('1', $form['fields'], true), json_encode($form));
sql("UPDATE #__extensions SET enabled = 0 WHERE type = 'plugin' AND folder = 'system' AND element = 'cache'");
array_map('unlink', glob("$directory/cache/page/*") ?: []);
clearCache();

echo "The editor\n";
$html    = openEditor($admin, $page);
$options = editorOptions($html);
closePage($admin, $page);
$tools = $options['tools'] ?? [];
check('it gets the words and forms', ($tools['texts']['password'] ?? '') === 'Password'
    && ($tools['forms']['search']['fields']['query'] ?? '') === 'q' && isset($tools['forms']['login']), json_encode(
        $tools
    ));
check('as for a guest, without anything secret', !isset($tools['forms']['logout'])
    && $tools['forms']['login']['hidden'] === [] && $tools['languages'] === []);
check('the addresses are those of the website', has($tools['pages']['reset'] ?? '', 'reset')
    && !has($tools['pages']['reset'], 'administrator') && $tools['pages']['register'] === '');

act($admin, 'trash', $page);
act($admin, 'delete', $page);
check('', true);
