<?php

/**
 * Tests the styles of pages and the global colours and fonts: saving, permissions, and what visitors get.
 *
 * install-cycle.sh runs this after pages.php, which has made the user "manager". By hand, on a test site only:
 * php tests/joomla/design.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

const SETTINGS = '#__bootcraft_settings';

/**
 * What the editor gets with the page.
 *
 * @return array<string, mixed>
 */
function designOf(string $html): array
{
    preg_match('~<script type="application/json" class="joomla-script-options new">(.*?)</script>~s', $html, $match);

    return json_decode($match[1] ?? '', true)['com_bootcraft.editor']['design'] ?? [];
}

/**
 * Saves the colours and fonts as the editor does.
 *
 * @param array<string, mixed> $design
 *
 * @return array{success: bool, message: ?string, data: ?array<string, mixed>}
 */
function saveDesign(Browser $browser, array $design, string $revision, string $token): array
{
    $json = $browser->post('administrator/index.php?option=com_bootcraft&format=json', [
        'task' => 'design.save', 'design' => json_encode($design), 'revision' => $revision, $token => 1,
    ]);

    return (json_decode($json, true) ?: []) + ['success' => false, 'message' => $json, 'data' => null];
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);

echo "Styles\n";
$old = '{"schemaVersion":1,"root":[{"id":"s1","type":"section","version":1,"props":{"container":"fixed"},"children":'
    . '[{"id":"h1","type":"heading","version":1,"props":{"text":"From 0.9","level":2,"align":{"base":"start"}},'
    . '"children":[]}]}]}';
save($admin, 0, ['title' => 'Styled page', 'published' => 1, 'content' => $old]);
$id = newest();
sql('UPDATE ' . TABLE . ' SET content = ? WHERE id = ?', [$old, $id]);
$view = "index.php?option=com_bootcraft&view=page&id=$id";

check('a page in the first format is shown', has($visitor->get($view), '<h2>From 0.9</h2>'));
check('without any style tag of ours', !has($visitor->get($view), 'bootcraft-style', '--bootcraft-'));
$new = str_replace('"schemaVersion":1', '"schemaVersion":2', $old);
check('and opens in the editor in the new one', editorPage(openEditor($admin, $id)) === $new);

$styled = str_replace(
    '"props":{"container":"fixed"}',
    '"props":{"container":"fixed"},"styles":{"paddingTop":{"base":40,"md":80},'
        . '"backgroundColor":{"base":"global:brand"}}',
    $new
);
$answer = saveContent($admin, $id, $styled);
check('styles are saved', $answer['success'] && column($id, 'content') === $styled, json_encode($answer));
$html = $visitor->get($view);
check('visitors get their CSS in the head', preg_match(
    '~<style[^>]*>[^<]*\.bootcraft-style-s1\.bootcraft-style-s1\{padding-top:40px;'
        . 'background-color:var\(--bootcraft-color-brand\);\}'
        . '@media \(min-width:768px\)\{[^<]*</style>.*<body~s',
    $html
) === 1 && has($html, '<section class="bootcraft-style-s1">'));
$attack = str_replace('global:brand', 'red}</style><script>alert(1)</script>', $styled);
$answer = saveContent($admin, $id, $attack);
check('a colour that is none is refused', $admin->status === 422 && column($id, 'content') === $styled
    && ($answer['data']['problems'][0]['path'] ?? '') === '/root/0/styles/backgroundColor/base');

echo "Global colours and fonts\n";
$html   = openEditor($admin, $id);
$before = designOf($html);
preg_match('/"token":"([0-9a-f]{32})"/', $html, $match);
$token  = $match[1];
$brand  = ['id' => 'brand', 'title' => 'Brand <b>', 'value' => '#0b6b61'];
$font   = ['id' => 'headings', 'title' => 'Headings', 'stack' => 'serif', 'family' => 'Fira Sans'];
$design = ['colors' => [$brand], 'fonts' => [$font]];

check('there are none at first', $before['design'] === ['colors' => [], 'fonts' => []] && $before['revision'] === ''
    && $before['mayChange'] === true, json_encode($before));
$answer = saveDesign($admin, $design, '', str_repeat('0', 32));
check('without a valid form token, nothing is saved', $admin->status === 403 && $answer['data'] === null
    && (int) value('SELECT COUNT(*) FROM ' . SETTINGS) === 0);
$answer = saveDesign($admin, $design, '', $token);
check('they are saved', $answer['success'] && $answer['data']['design'] === $design
    && has($answer['data']['css'], '--bootcraft-color-brand:#0b6b61;'), json_encode($answer));
$first = $answer['data']['revision'] ?? '';
check('visitors get the colour', has($visitor->get($view), ':root{--bootcraft-color-brand:#0b6b61;'));
check('the editor gets both, escaped', designOf(openEditor($admin, $id))['design'] === $design);

$answer = saveDesign($admin, ['colors' => []], '', $token);
check('nobody overwrites what they have not seen', $admin->status === 409 && has($answer['message'], 'Somebody else'));
$answer = saveDesign($admin, ['colors' => [['value' => 'red;}</style>'] + $brand]], $first, $token);
check('a colour that is none is refused', $admin->status === 422
    && ($answer['data']['problems'][0]['path'] ?? '') === '/colors/0/value', json_encode($answer));

$design['colors'][0]['value'] = '#aa0000';
$answer = saveDesign($admin, $design, $first, $token);
$html   = $visitor->get($view);
check('a change reaches visitors at once', $answer['success'] && has($html, '--bootcraft-color-brand:#aa0000;')
    && !has($html, '#0b6b61'));
check('and leaves the page as it was', column($id, 'content') === $styled);
$answer = saveDesign($admin, $design, $answer['data']['revision'], $token);
check('saving the same again is no problem', $answer['success']);

echo "Permissions\n";
$manager = new Browser($address);
$manager->logIn('manager', $password);
$allowed = ['core.manage' => [6 => 1], 'core.edit' => [6 => 1]];
setRules('com_bootcraft', $allowed);
closePage($admin, $id);
$html = openEditor($manager, $id);
$seen = designOf($html);
check('people who edit pages may use them, but not change them', $seen['design'] === $design && !$seen['mayChange']);
preg_match('/"token":"([0-9a-f]{32})"/', $html, $match);
$answer = saveDesign($manager, ['colors' => []], $seen['revision'], $match[1]);
check('the server refuses it, too', $manager->status === 403 && $answer['data'] === ['problems' => []]);
setRules('com_bootcraft', $allowed + ['design.edit' => [6 => 1]]);
$answer = saveDesign($manager, ['colors' => [], 'fonts' => [$font]], $seen['revision'], $match[1]);
check('with the permission, they may', $answer['success'], json_encode($answer));
check('a colour that is gone does no harm', has($visitor->get($view), 'From 0.9', 'var(--bootcraft-color-brand)'));
$token = $visitor->token('index.php?option=com_users&view=login');
saveDesign($visitor, $design, $answer['data']['revision'], $token);
check('visitors cannot save them', has((string) value('SELECT value FROM ' . SETTINGS), '"colors":[]'));

sql('UPDATE ' . SETTINGS . " SET value = '{'");
check('damaged colours do not take pages down', has($visitor->get($view), 'From 0.9') && $visitor->status === 200);

closePage($manager, $id);
sql('DELETE FROM ' . SETTINGS);
setRules('com_bootcraft', []);
sql('DELETE FROM ' . TABLE . ' WHERE id = ?', [$id]);
check('', true);
