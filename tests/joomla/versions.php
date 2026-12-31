<?php

/**
 * Tests the versions of pages, two people who work on the same page, saved sections and page templates.
 *
 * install-cycle.sh runs this after pages.php, which has made the user "manager". By hand, on a test site only:
 * php tests/joomla/versions.php <site directory> <site address> <administrator password>
 *
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

const SECTIONS = '#__sfpagebuilder_sections';

function heading(string $text): string
{
    return page(element('h1', 'heading', ['text' => $text]));
}

/**
 * How many versions of a page there are.
 */
function versions(int $id): int
{
    return (int) value('SELECT COUNT(*) FROM #__history WHERE item_id = ?', ["com_sfpagebuilder.page.$id"]);
}

function setVersions(int $isOn, int $limit): void
{
    sql(
        "UPDATE #__extensions SET params = JSON_SET(params, '$.save_history', ?, '$.history_limit', ?)"
            . " WHERE element = 'com_sfpagebuilder'",
        [$isOn, $limit]
    );
    clearCache();
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$again   = new Browser($address);
$manager = new Browser($address);
$rules   = [
    'core.manage' => [6 => 1], 'core.create' => [6 => 1], 'core.edit' => [6 => 1], 'core.delete' => [6 => 0],
];
setRules('com_sfpagebuilder', $rules);
$admin->logIn('admin', $password);
$again->logIn('admin', $password);
$manager->logIn('manager', $password);

echo "Versions\n";
save($admin, 0, ['title' => 'Versions', 'content' => '']);
$id    = newest();
$token = editorOptions(openEditor($admin, $id))['token'];
check('a new page has none', versions($id) === 0);
saveContent($admin, $id, heading('One'), $token);
saveContent($admin, $id, heading('Two'), $token);
saveContent($admin, $id, heading('Two'), $token);
check('every change makes one, and saving the same again does not', versions($id) === 2, (string) versions($id));
$answer = callTask($admin, 'page.versions', $token, ['id' => $id]);
$list   = $answer['data']['versions'] ?? [];
check('the editor gets the list, the newest first', $answer['data']['isOn'] && count($list) === 2
    && array_column($list, 'isCurrent') === [true, false] && $list[0]['by'] === 'Admin', json_encode($answer));
$answer = callTask($admin, 'page.version', $token, ['id' => $id, 'version' => $list[1]['id']]);
check('and a version with a preview', has((string) json_encode($answer['data']['page'] ?? ''), '"One"')
    && has($answer['data']['html'], '<h2>One</h2>') && $answer['data']['unavailable'] === [], json_encode($answer));
$answer = saveContent($admin, $id, json_encode($answer['data']['page']), $token);
check('an earlier version can be restored', $answer['success'] && has((string) column($id, 'content'), '"One"')
    && versions($id) === 3, json_encode($answer));
save($admin, $id, ['title' => 'Versions 2', 'alias' => 'versions']);
closePage($admin, $id);
check('settings do not make a version', versions($id) === 3 && column($id, 'title') === 'Versions 2');

$old = heading('Before 0.14');
sql('UPDATE ' . TABLE . " SET content = ?, modified = '2026-01-02 03:04:05' WHERE id = ?", [$old, $id]);
saveContent($admin, $id, heading('After'));
closePage($admin, $id);
check('what was saved without versions is kept before it is replaced', (int) value(
    "SELECT COUNT(*) FROM #__history WHERE item_id = ? AND save_date = '2026-01-02 03:04:05'"
        . " AND version_data LIKE '%Before 0.14%'",
    ["com_sfpagebuilder.page.$id"]
) === 1);

save($admin, 0, ['title' => 'Another', 'content' => heading('Secret')]);
$other   = newest();
$foreign = value('SELECT version_id FROM #__history WHERE item_id = ?', ["com_sfpagebuilder.page.$other"]);
setRules("com_sfpagebuilder.page.$other", ['core.edit' => [6 => 0]]);
$mine    = editorOptions(openEditor($manager, $id))['token'];
$answer  = callTask($manager, 'page.version', $mine, ['id' => $id, 'version' => $foreign]);
check('a version belongs to its page', $manager->status === 404 && !has(json_encode($answer), 'Secret'));
$answer  = callTask($manager, 'page.version', $mine, ['id' => $other, 'version' => $foreign]);
check('and needs the permission to edit the page', $manager->status === 403 && !has(json_encode($answer), 'Secret'));
callTask($manager, 'page.versions', $mine, ['id' => $other]);
check('the list too', $manager->status === 403);
callTask($manager, 'page.versions', str_repeat('0', 32), ['id' => $id]);
check('and a valid form token', $manager->status === 403);

$code = page(element('r1', 'html', ['code' => '<script>a()</script>', 'askFirst' => false]));
closePage($manager, $id);
saveContent($admin, $id, $code);
saveContent($admin, $id, heading('Without raw HTML'));
closePage($admin, $id);
$mine   = editorOptions(openEditor($manager, $id))['token'];
$list   = callTask($manager, 'page.versions', $mine, ['id' => $id])['data']['versions'];
$answer = callTask($manager, 'page.version', $mine, ['id' => $id, 'version' => $list[1]['id']]);
$answer = saveContent($manager, $id, json_encode($answer['data']['page']), $mine);
check('a version does not bring back raw HTML without the permission', $manager->status === 422
    && !has((string) column($id, 'content'), 'script'), json_encode($answer));
closePage($manager, $id);

setVersions(1, 3);
foreach (['A', 'B', 'C', 'D'] as $text) {
    saveContent($admin, $id, heading("Text $text"));
}
check('only as many are kept as the options say', versions($id) === 3
    && (int) value("SELECT COUNT(*) FROM #__history WHERE item_id = ? AND version_data REGEXP 'Text [BCD]'", [
        "com_sfpagebuilder.page.$id",
    ]) === 3);
setVersions(0, 3);
$answer = saveContent($admin, $id, heading('E'));
check('they can be switched off', $answer['success'] && versions($id) === 3);
check('and the editor knows', callTask(
    $admin,
    'page.versions',
    $admin->token(LIST_VIEW),
    ['id' => $id]
)['data']['isOn'] === false);
setVersions(1, 50);
closePage($admin, $id);

$admin->get('administrator/index.php?option=com_config&view=component&component=com_sfpagebuilder');
check('the options open', $admin->status === 200);
act($admin, 'trash', $other);
act($admin, 'delete', $other);
check('a deleted page takes its versions along', column($other, 'id') === null && versions($other) === 0);

echo "Two people on one page\n";
$seen   = editorOptions(openEditor($admin, $id));
$html   = openEditor($manager, $id);
check('a page that somebody has open does not open for others', editorPage($html) === ''
    && has($html, 'Admin has been working on this page since'));
$html   = $manager->get("administrator/index.php?option=com_sfpagebuilder&task=page.edit&id=$id");
check('nor do its settings', !has($html, 'jform[title]') && has($html, 'Admin has been working on this page since'));

// An administrator releases the page, and somebody else opens it.
sql('UPDATE ' . TABLE . ' SET checked_out = NULL, checked_out_time = NULL WHERE id = ?', [$id]);
$theirs = editorOptions(openEditor($manager, $id));
$answer = saveContent($admin, $id, heading('Too late'), $seen['token'], $seen['revision']);
check('whoever has lost the page cannot save it', $admin->status === 409
    && $answer['data']['conflict']['isOpen'] === true
    && $answer['data']['conflict']['by'] === 'Manager' && !has((string) column($id, 'content'), 'Too late'));
closePage($admin, $id);
check('nor release it by closing', (int) column($id, 'checked_out')
    === (int) value("SELECT id FROM #__users WHERE username = 'manager'"));
$html = $admin->get("administrator/index.php?option=com_sfpagebuilder&view=page&layout=builder&tmpl=component&id=$id");
check('nor open it again', editorPage($html) === '');
$answer = saveContent($manager, $id, heading('By manager'), $theirs['token'], $theirs['revision']);
check('the other one can save', $answer['success'], json_encode($answer));
closePage($manager, $id);
$answer = saveContent($admin, $id, heading('Too late'), null, $seen['revision']);
check('afterwards, nothing is overwritten unnoticed', $admin->status === 409
    && $answer['data']['conflict']['isOpen'] === false && $answer['data']['conflict']['by'] === 'Manager'
    && has((string) column($id, 'content'), 'By manager'), json_encode($answer));
check('the answer holds what is stored now', has($answer['data']['conflict']['stored']['html'], 'By manager'));
$answer = saveContent($admin, $id, heading('On purpose'), null, $answer['data']['conflict']['revision']);
check('it can be replaced on purpose', $answer['success'] && has((string) column($id, 'content'), 'On purpose'));
check('and the replaced version is kept', (int) value(
    'SELECT COUNT(*) FROM #__history WHERE item_id = ? AND version_data LIKE ?',
    ["com_sfpagebuilder.page.$id", '%By manager%']
) === 1);

$first  = editorOptions(openEditor($admin, $id));
$second = editorOptions(openEditor($again, $id));
saveContent($admin, $id, heading('First window'), $first['token'], $first['revision']);
saveContent($again, $id, heading('Second window'), $second['token'], $second['revision']);
check('the same person in two windows is told, too', $again->status === 409
    && has((string) column($id, 'content'), 'First window'));
$answer = saveContent($again, $id, (string) column($id, 'content'), $second['token'], $second['revision']);
check('an answer that got lost is no conflict', $answer['success'], json_encode($answer));
$answer = saveContent($admin, $id, heading('No revision'), $first['token'], '');
check('an editor that does not say what it has seen cannot save', $admin->status === 409);
sql('UPDATE ' . TABLE . ' SET checked_out = NULL WHERE id = ?', [$id]);
saveContent($admin, $id, heading('Reserved'), $first['token']);
check('saving reserves a page again that was released', (int) column($id, 'checked_out') > 0);
closePage($admin, $id);

// Both send at the same moment.
$tokens = [];
foreach ([$admin, $again] as $i => $browser) {
    $tokens[$i] = editorOptions(openEditor($browser, $id));
}
$handles = curl_multi_init();
foreach ([$admin, $again] as $i => $browser) {
    curl_multi_add_handle($handles, $browser->prepare('administrator/index.php?option=com_sfpagebuilder&format=json', [
        'task' => 'page.saveContent', 'id' => $id, 'content' => heading("Moment $i"), $tokens[$i]['token'] => 1,
        'revision' => $tokens[$i]['revision'],
    ]));
}
do {
    curl_multi_exec($handles, $running);
    curl_multi_select($handles);
} while ($running > 0);
$statuses = [];
while ($done = curl_multi_info_read($handles)) {
    $statuses[] = curl_getinfo($done['handle'], CURLINFO_RESPONSE_CODE);
    curl_multi_remove_handle($handles, $done['handle']);
}
sort($statuses);
check('of two at the same moment, only one is saved', $statuses === [200, 409], json_encode($statuses));
closePage($admin, $id);

echo "Settings\n";
$edit = "administrator/index.php?option=com_sfpagebuilder&task=page.edit&id=$id";
$form = static function (string $html): array {
    preg_match('/name="jform\[seenSettings\]"[^>]*value="([^"]*)"/', $html, $seen);
    preg_match('/name="([0-9a-f]{32})" value="1"/', $html, $token);

    return [$seen[1] ?? '', $token[1] ?? ''];
};
$send = static fn (Browser $browser, array $form, string $title): string => $browser->post(
    "administrator/index.php?option=com_sfpagebuilder&layout=edit&id=$id",
    ['jform' => ['id' => $id, 'title' => $title, 'alias' => 'versions', 'published' => 1, 'access' => 1,
        'language' => '*', 'seenSettings' => $form[0]], 'task' => 'page.apply', $form[1] => 1]
);
$mine  = $form($admin->get($edit));
$yours = $form($again->get($edit));
check('the form says what it shows', $mine[0] !== '' && $mine[0] === $yours[0]);
$send($admin, $mine, 'Title by the first');
$html  = $send($again, $yours, 'Title by the second');
check('changed settings are not overwritten unnoticed', column($id, 'title') === 'Title by the first'
    && has(messages($html), 'Admin has changed the settings'), messages($html));
check('the entries are still there', has($html, 'value="Title by the second"'));
$html  = $send($again, $form($html), 'Title by the second');
check('and can be saved on purpose', column($id, 'title') === 'Title by the second', messages($html));
closePage($again, $id);

echo "Saved sections\n";
$token  = $admin->token(LIST_VIEW);
$answer = callTask($admin, 'library.add', $token, ['title' => ' Our  <b>offer ', 'content' => heading('Offer')]);
$first  = (int) value('SELECT MAX(id) FROM ' . SECTIONS);
check('a section is saved', $answer['success'] && value('SELECT title FROM ' . SECTIONS) === 'Our offer', json_encode([
    $answer, value('SELECT title FROM ' . SECTIONS),
]));
$mine   = $manager->token(LIST_VIEW);
$answer = callTask($manager, 'library.all', $mine);
check('others see it, but may not delete it', count($answer['data']['sections']) === 1
    && $answer['data']['sections'][0]['by'] === 'Admin'
    && !$answer['data']['sections'][0]['mayDelete'], json_encode($answer));
$answer = callTask($manager, 'library.section', $mine, ['section' => $first]);
check('and can use it', has($answer['data']['html'] ?? '', '<h2>Offer</h2>'), json_encode($answer));
callTask($manager, 'library.remove', $mine, ['section' => $first]);
check('deleting is refused on the server, too', $manager->status === 422
    && value('SELECT COUNT(*) FROM ' . SECTIONS) == 1);
callTask($manager, 'library.add', $mine, ['title' => 'Script', 'content' => $code]);
check('raw HTML needs its permission', $manager->status === 422 && value('SELECT COUNT(*) FROM ' . SECTIONS) == 1);

foreach (
    [
        'no name'       => ['title' => ' ', 'content' => heading('A')],
        'a long name'   => ['title' => str_repeat('a', 101), 'content' => heading('A')],
        'no JSON'       => ['title' => 'A', 'content' => '{'],
        'no section'    => ['title' => 'A', 'content' => '{"schemaVersion":2,"root":[]}'],
        'other element' => ['title' => 'A', 'content' => page(element('x', 'nobody/knows'))],
    ] as $what => $fields
) {
    callTask($admin, 'library.add', $token, $fields);
    check("$what is refused", $admin->status === 422 && value('SELECT COUNT(*) FROM ' . SECTIONS) == 1);
}

callTask($manager, 'library.add', str_repeat('0', 32), ['title' => 'A', 'content' => heading('A')]);
check('without a valid form token, nothing is saved', $manager->status === 403);
callTask($manager, 'library.add', $mine, ['title' => 'Own', 'content' => heading('Own')]);
$own = (int) value('SELECT MAX(id) FROM ' . SECTIONS);
callTask($manager, 'library.remove', $mine, ['section' => $own]);
check('own sections can be deleted', $own !== $first && value('SELECT COUNT(*) FROM ' . SECTIONS) == 1);
setRules('com_sfpagebuilder', ['core.create' => [6 => 0]] + $rules);
callTask($manager, 'library.add', $mine, ['title' => 'A', 'content' => heading('A')]);
check('saving one needs the permission to create', $manager->status === 422);
check('the editor does not offer it then', editorOptions(openEditor($manager, $id))['mayStore'] === false);
closePage($manager, $id);
setRules('com_sfpagebuilder', ['core.manage' => [6 => 1], 'core.create' => [6 => 0], 'core.edit' => [6 => 0],
    'core.edit.own' => [6 => 0]]);
callTask($manager, 'library.section', $mine, ['section' => $first]);
check('people who do not work on pages do not get them', $manager->status === 403);

echo "Page templates\n";
$answer = callTask($admin, 'library.all', $token);
$names  = array_column($answer['data']['templates'], 'id');
check('there is a set to start with', count($names) >= 6, json_encode($names));

foreach ($names as $name) {
    $answer = callTask($admin, 'library.template', $token, ['template' => $name]);
    check("$name can be shown", $answer['success'] && has($answer['data']['html'], '<h1')
        && $answer['data']['unavailable'] === []);
}

callTask($admin, 'library.template', $token, ['template' => '../definitions/text']);
check('nothing else can be read', $admin->status === 422);

setRules('com_sfpagebuilder', $rules);
check('', true);
