<?php

/**
 * Tests raw HTML: who may save it, pages that hold it already, AI access, and what visitors get.
 *
 * install-cycle.sh runs this after pages.php, which has made the user "manager". By hand, on a test site only:
 * php tests/joomla/html.php <site directory> <site address> <administrator password>
 *
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';
require __DIR__ . '/app.php';

/**
 * Whether the editor offers raw HTML.
 */
function isOffered(string $html): ?bool
{
    return preg_match('/"mayUseHtml":(true|false)/', $html, $match) ? $match[1] === 'true' : null;
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$visitor = new Browser($address);
$manager = new Browser($address);
$group   = (int) value(
    "SELECT group_id FROM #__user_usergroup_map JOIN #__users ON id = user_id WHERE username = 'manager'"
);
$rules   = ['core.manage' => [$group => 1], 'core.create' => [$group => 1], 'core.edit' => [$group => 1]];
setRules('com_sfpagebuilder', $rules);
$admin->logIn('admin', $password);
$manager->logIn('manager', $password);

$code = '<p class="raw" onclick="a()">Raw & "real"</p><script>window.raw = 1;</script>';
$raw  = static fn (string $code, bool $askFirst = false, string $id = 'h1'): array
    => element($id, 'html', ['code' => $code, 'askFirst' => $askFirst]);
$text = static fn (string $text): array => element('t1', 'heading', ['text' => $text]);

echo "Raw HTML: the permission\n";
save($manager, 0, ['title' => 'Raw', 'content' => page($raw($code))]);
$id   = newest();
$view = "index.php?option=com_sfpagebuilder&view=page&id=$id";
sql('UPDATE ' . TABLE . ' SET published = 1 WHERE id = ?', [$id]);
check('it is off at first', !has((string) column($id, 'content'), 'html'), (string) column($id, 'content'));
$answer = saveContent($manager, $id, page($raw($code)));
check('saving it is refused', $manager->status === 422 && !has((string) column($id, 'content'), 'html'));
check('with a reason', has(
    $answer['data']['problems'][0]['message'] ?? '',
    'You do not have the permission for raw HTML.'
), json_encode($answer));
check('the editor does not offer it', isOffered(openEditor($manager, $id)) === false);
closePage($manager, $id);

check('Super Users are offered it', isOffered(openEditor($admin, $id)) === true);
$answer = saveContent($admin, $id, page($text('Old'), $raw($code)));
check('and can save it', $answer['success'], json_encode($answer));
check('exactly as it was written', json_decode(
    (string) column($id, 'content'),
    true
)['root'][0]['children'][1]['props']['code'] === $code);
closePage($admin, $id);
$html = $visitor->get($view);
check('visitors get it as it is', has($html, "<div class=\"sfpb-html\">$code</div>"));

echo "Raw HTML: pages that hold it already\n";
$answer = saveContent($manager, $id, page($text('New'), $raw($code)));
check('others can change the rest of the page', $answer['success'] && has((string) column($id, 'content'), 'New')
    && has($visitor->get($view), $code), json_encode($answer));
$answer = saveContent($manager, $id, page($raw($code), $text('New')));
check('and move it', $answer['success']);
$before = (string) column($id, 'content');

foreach (
    [
        'change it'                      => [$raw("$code<b>"), $text('New')],
        'change whether visitors are asked' => [$raw($code, true), $text('New')],
        'copy it'                        => [$raw($code), $raw($code, false, 'h2')],
        'put it into another element'    => [element('t1', 'html', ['code' => $code])],
    ] as $what => $content
) {
    saveContent($manager, $id, page(...$content));
    check("but not $what", $manager->status === 422 && column($id, 'content') === $before);
}

closePage($manager, $id);
save($manager, 0, ['title' => 'Copy', 'content' => page($raw($code))]);
check('nor copy it to another page', !has((string) column(newest(), 'content'), 'html'));
sql('DELETE FROM ' . TABLE . ' WHERE id = ?', [newest()]);
$answer = saveContent($manager, $id, page($text('New')));
check('and they can delete it', $answer['success']);
saveContent($manager, $id, $before);
check('but then not bring it back', $manager->status === 422);
closePage($manager, $id);

echo "Raw HTML: a group with the permission\n";
setRules('com_sfpagebuilder', $rules + ['html.edit' => [$group => 1]]);
$answer = saveContent($manager, $id, page($raw($code, true)));
check('the permission can be given to a group', $answer['success'], json_encode($answer));
closePage($manager, $id);
$html = $visitor->get($view);
check('nothing of it is used before visitors agree', has($html, 'data-code="&lt;p class=', 'js/html.js', 'Load content')
    && !has($html, 'window.raw = 1;</script>') && !has($html, 'class="raw"'));
setRules('com_sfpagebuilder', $rules);
saveContent($manager, $id, page($raw('<i>x</i>')));
check('taking it away counts at once', $manager->status === 422);
check('and leaves pages as they are', has($visitor->get($view), 'data-code="&lt;p class='));
closePage($manager, $id);

echo "Raw HTML: AI apps\n";
setAccess(1);
$base = "$address/" . API;
setRules('com_sfpagebuilder', $rules + ['ai.connect' => [$group => 1]]);
$new  = ['title' => 'By AI', 'elements' => [['type' => 'section', 'children' => [$raw($code)]]]];
$app  = new App($base);
$html = $manager->get(substr($app->start(), strlen($address) + 1));
check('users without the permission are not asked', has($html, 'ai.allow') && !has($html, 'name="html"'));
$url  = $manager->locationOf(AI_VIEW, question($html) + [
    'task' => 'ai.allow', 'access' => 'pages:draft', 'html' => 1,
]);
$keys = $app->finish($url);
check('and cannot allow it', $keys['scope'] === 'pages:read pages:draft', json_encode($keys));

$count  = countPages();
$plain  = new App($base);
$keys   = connect($plain, $admin, 'pages:publish');
$answer = $plain->use('create_page', $new);
check('an app of a Super User does not get it by itself', !str_contains($keys['scope'], 'html')
    && has($answer['refused'] ?? '', 'permission for raw HTML') && countPages() === $count, json_encode($answer));
$page   = $plain->use('get_page', ['id' => $id]);
$answer = $plain->use('edit_elements', ['id' => $id, 'revision' => $page['revision'], 'operations' => [
    ['op' => 'add', 'parent' => 's1', 'element' => ['type' => 'heading', 'props' => ['text' => 'By AI']]],
]]);
check('but can work on a page that holds it', has((string) column($id, 'content'), 'By AI', 'window.raw'));
$answer = $plain->use('edit_elements', ['id' => $id, 'revision' => $answer['revision'], 'operations' => [
    ['op' => 'set', 'id' => 'h1', 'props' => ['code' => '<script>evil()</script>']],
]]);
check('without changing it', has($answer['refused'] ?? '', 'raw HTML')
    && !has((string) column($id, 'content'), 'evil'));
$answer = $plain->use('create_page', ['title' => 'Copy', 'copyOf' => $id]);
check('or copying it', has($answer['refused'] ?? '', 'raw HTML') && countPages() === $count);

$withHtml = new App($base);
$html     = $admin->get(substr($withHtml->start(), strlen($address) + 1));
check('Super Users are asked, and the box is empty', has($html, 'name="html"', 'Also use raw HTML')
    && preg_match('/<input[^>]*name="html"[^>]*checked/', $html) === 0);
$keys = $withHtml->finish($admin->locationOf(AI_VIEW, question($html) + [
    'task' => 'ai.allow', 'access' => 'pages:draft', 'html' => 1,
]));
check('then the app may use it', $keys['scope'] === 'pages:read pages:draft pages:html', json_encode($keys));
$page = $withHtml->use('create_page', $new);
check('and its page is not published', has((string) column((int) ($page['id'] ?? 0), 'content'), 'window.raw')
    && $page['status'] === 'unpublished', json_encode($page));
check('the list of apps says it', has($admin->get(AI_VIEW), 'Also use raw HTML'));
sql('DELETE FROM ' . TABLE . ' WHERE id = ?', [(int) ($page['id'] ?? 0)]);

// The user loses the permission after connecting.
setRules('com_sfpagebuilder', $rules + ['ai.connect' => [$group => 1], 'html.edit' => [$group => 1]]);
$later = new App($base);
$html  = $manager->get(substr($later->start(), strlen($address) + 1));
$keys  = $later->finish($manager->locationOf(AI_VIEW, question($html) + [
    'task' => 'ai.allow', 'access' => 'pages:draft', 'html' => 1,
]));
$page  = $later->use('create_page', $new);
check('an app of a group with the permission can use it', isset($page['id']), json_encode($page));
sql('DELETE FROM ' . TABLE . ' WHERE id = ?', [(int) ($page['id'] ?? 0)]);
setRules('com_sfpagebuilder', $rules + ['ai.connect' => [$group => 1]]);
$count  = countPages();
$answer = $later->use('create_page', $new);
check('and loses it together with the user', has($answer['refused'] ?? '', 'raw HTML') && countPages() === $count);

sql('DELETE FROM #__sfpagebuilder_keys');
sql('DELETE FROM #__sfpagebuilder_connections');
sql('DELETE FROM ' . TABLE . ' WHERE id = ?', [$id]);
setAccess(0);
setRules('com_sfpagebuilder', []);
check('', true);
