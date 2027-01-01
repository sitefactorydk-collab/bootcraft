<?php

/**
 * Tests elements that are made on the website: by an AI app and from files, their approval, their permissions, and what
 * pages show.
 *
 * install-cycle.sh runs this after addons.php. By hand, on a test site only, because it creates pages, users and
 * elements: php tests/joomla/elements.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';
require __DIR__ . '/app.php';

const GUIDE = __DIR__ . '/../../packages/mcp/resources/element-guide.md';
const ELEMENTS_VIEW = 'administrator/index.php?option=com_bootcraft&view=elements';
const ELEMENT_VIEW = 'administrator/index.php?option=com_bootcraft&view=element&name=';

function countElements(): int
{
    return (int) value('SELECT COUNT(*) FROM #__bootcraft_elements');
}

/**
 * Presses a button on the screen of an element.
 *
 * @param array<string, string> $changes Fields that are sent differently.
 */
function press(Browser $browser, string $task, string $name, array $changes = []): string
{
    $html = $browser->get(ELEMENT_VIEW . $name);
    preg_match('/name="revision" value="([0-9a-f]{32})"/', $html, $revision);
    preg_match('/name="([0-9a-f]{32})" value="1"/', $html, $token);

    return $browser->post(ELEMENTS_VIEW, $changes + [
        'task' => "element.$task", 'name' => $name, 'revision' => $revision[1] ?? '', $token[1] ?? 'none' => 1,
    ]);
}

[$directory, $address, $password] = site($argv);

$base    = "$address/" . API;
$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);
$view = static fn (int $id): string => $visitor->get("index.php?option=com_bootcraft&view=page&id=$id");
setRules('com_bootcraft', []);
setAccess(1);

echo "Making elements has to be allowed\n";
$plain = new App($base, 'Plain');
connect($plain, $admin, 'pages:publish');
$names = array_column($plain->ask('tools/list')['result']['tools'], 'name');
check('an app that was not allowed to has no tools for it', !in_array('create_custom_element', $names, true));
preg_match('/```json\n(.*?)```/s', (string) file_get_contents(GUIDE), $match);
$example = json_decode($match[1], true, 64, JSON_THROW_ON_ERROR);
$text    = $plain->use('create_custom_element', $example)['refused'] ?? '';
check('and is refused', has($text, 'not allowed you to make elements') && countElements() === 0, $text);
$app  = new App($base, 'Maker');
$html = $admin->get(substr($app->start(), strlen($address) + 1));
check('the question offers it, switched off', preg_match('/<input[^>]*name="elements"[^>]*>/', $html, $match) === 1
    && !has($match[0], 'checked'));
$keys = connect($app, $admin, 'pages:draft', true);
check('the user can allow it', ($keys['scope'] ?? '') === 'pages:read pages:draft elements:draft', json_encode($keys));
check('the list of apps shows it', has($admin->get(AI_VIEW), 'Also make new elements'));

echo "A draft\n";
check('the app gets the guide', has($app->use('get_element_guide')['guide'] ?? '', 'create_custom_element'));
$preview = $app->use('preview_custom_element', $example);
check('it can preview the element', has($preview['html'] ?? '', '<strong>Haircut</strong>'), json_encode($preview));
check('which saves nothing', countElements() === 0);
$bad  = ['css' => '.custom-price-list { background: url(https://evil.example/a.png) }'] + $example;
$text = $app->use('create_custom_element', $bad)['refused'] ?? '';
check('mistakes are explained', has($text, 'css, line 1', 'must not load anything') && countElements() === 0, $text);
$example['description'] = 'Names with <b>prices</b>.';
$made = $app->use('create_custom_element', $example);
check('it saves a draft', ($made['status'] ?? '') === 'draft' && countElements() === 1, json_encode($made));
$content = [['type' => 'section', 'children' => [['type' => 'custom/price-list', 'props' => [
    'heading' => 'Prices', 'accent' => '#0B6B61', 'columns' => ['base' => 1, 'md' => 3],
    'items'   => [['name' => 'A & <b>', 'price' => '1', 'details' => '<p>Text</p>', 'highlight' => true]],
]]]]];
$text = $app->use('create_page', ['title' => 'Too early', 'elements' => $content])['refused'] ?? '';
check('pages cannot use it', has($text, 'the user has to approve it first'), $text);
$plainPage = $app->use('create_page', ['title' => 'Without', 'elements' => []])['id'];
$offered   = static function () use ($admin, $plainPage): bool {
    $html = str_replace('\/', '/', openEditor($admin, $plainPage));
    closePage($admin, $plainPage);

    return has($html, '"type":"custom/price-list"');
};
check('the editor does not offer it', !$offered());
$canvas = 'index.php?option=com_bootcraft&view=canvas&tmpl=component';
check('visitors get nothing of it', !has($visitor->get($canvas), 'price-list'));

echo "Approval\n";
check('the page list leads to the elements', has($admin->get(LIST_VIEW), 'view=elements'));
$html = $admin->get(ELEMENTS_VIEW);
check('they are listed as drafts', has($html, 'name=price-list', 'Draft</span>', 'with &lt;b&gt;prices&lt;/b&gt;'));
$html = $admin->get(ELEMENT_VIEW . 'price-list');
check('the screen shows everything, escaped', has(
    $html,
    'This is a draft',
    'grid-template-columns',
    '&quot;highlight&quot;',
    'Names with &lt;b&gt;prices'
) && !has($html, 'with <b>prices'));
check('and its link is the one that the app gets', $made['reviewUrl'] === "$address/" . ELEMENT_VIEW . 'price-list');
$approved = static fn (): bool => value('SELECT approved FROM #__bootcraft_elements') !== null;
$fields   = ['task' => 'element.approve', 'name' => 'price-list', 'revision' => $made['revision']];
$admin->post(ELEMENTS_VIEW, $fields + [str_repeat('0', 32) => 1]);
check('approving needs a valid form token', !$approved());
$admin->get(ELEMENTS_VIEW . '&' . http_build_query($fields + [$admin->token(ELEMENTS_VIEW) => 1]));
check('and does not work from an address', !$approved());
$edit    = ['name' => 'price-list', 'revision' => $made['revision']];
$app->use('change_custom_element', $edit + ['title' => 'Prices']);
$html    = press($admin, 'approve', 'price-list', ['revision' => $made['revision']]);
$text    = messages($html);
check('what has changed since it was shown is not approved', !$approved() && has($text, 'has changed in the'), $text);
$text = $app->use('change_custom_element', $edit + ['title' => 'Lost'])['refused'] ?? '';
check('nor can the app overwrite a newer draft', has($text, 'has changed since you read it'), $text);
$html = press($admin, 'approve', 'price-list');
check('the user approves it', $approved() && has($html, 'pages can use it'), messages($html));

echo "On a page\n";
$page = $app->use('create_page', ['title' => 'Prices', 'elements' => $content]);
$id   = (int) ($page['id'] ?? 0);
check('the app can use it now', $id > 0, json_encode($page));
act($admin, 'publish', $id);
act($admin, 'publish', $plainPage);
$body = '<div class="custom-price-list" style="--custom-price-list-accent:#0b6b61;--custom-price-list-columns:1;'
    . '--custom-price-list-columns-sm:1;--custom-price-list-columns-md:3;--custom-price-list-columns-lg:3;'
    . '--custom-price-list-columns-xl:3;--custom-price-list-columns-xxl:3;"><h2 class="h3">Prices</h2>'
    . '<ul class="custom-price-list-items list-unstyled"><li class="custom-price-list-item is-highlighted">'
    . '<strong>A &amp; &lt;b&gt;</strong><span>1</span><div><p>Text</p></div></li></ul></div>';
$html = $view($id);
check('visitors see it', $visitor->status === 200 && has($html, $body), $html);
$style = '/<style[^>]*>\s*\.custom-price-list-items \{/';
check('with its CSS', preg_match($style, $html) === 1);
check('which other pages do not load', !has($view($plainPage), 'custom-price-list'));
check('the preview in the editor gets the CSS', preg_match($style, $visitor->get($canvas)) === 1);
$html = str_replace('\/', '/', openEditor($admin, $id));
check('the editor offers it with its settings', has($html, '"type":"custom/price-list"', '"title":"Accent colour"'));
closePage($admin, $id);
$html = $admin->get(ELEMENTS_VIEW);
check('the list counts the page', preg_match('~name=price-list.*?<td>[1-9]\d*</td>~s', $html) === 1);

echo "A change\n";
$now  = $app->use('get_custom_element', ['name' => 'price-list']);
$edit = ['name' => 'price-list', 'revision' => $now['revision']];
$new  = json_decode(str_replace(
    ['"heading"', '"tag":"strong"'],
    ['"headline"', '"tag":"em"'],
    (string) json_encode(['settings' => $now['settings'], 'template' => $now['template']])
), true);
$text = $app->use('change_custom_element', $edit + $new)['refused'] ?? '';
check('what pages would lose is refused', has($text, 'saved with version 1 would lose this element'), $text);
$steps  = [['op' => 'rename', 'setting' => 'heading', 'to' => 'headline']];
$answer = $app->use('change_custom_element', $edit + $new + ['migration' => $steps]);
check('with a migration, it becomes version 2', ($answer['version'] ?? 0) === 2, json_encode($answer));
check('visitors keep the approved version', has($view($id), $body));
$html = $admin->get(ELEMENT_VIEW . 'price-list');
check('the screen shows both', has($html, 'A change waits', 'Changed', 'Show the approved version'));
press($admin, 'approve', 'price-list');
$html = $view($id);
check('after approval, the saved page has the new look and all its content', has(
    $html,
    str_replace('strong>', 'em>', $body)
), $html);
$now  = $app->use('get_custom_element', ['name' => 'price-list']);
$edit = ['name' => 'price-list', 'revision' => $now['revision']];
$text = $app->use('remove_custom_element', $edit)['refused'] ?? '';
check('the app cannot remove an approved element', has($text, 'Only the user can delete it') && $approved(), $text);

check('the screen counts the page that uses it', has($admin->get(ELEMENT_VIEW . 'price-list'), 'modules: 1.'));
sql("INSERT INTO #__bootcraft_modules (module_id, content, modified) SELECT 99999, content, NOW() FROM "
    . TABLE . ' WHERE id = ?', [$id]);
check('and modules', has($admin->get(ELEMENT_VIEW . 'price-list'), 'modules: 2.'));
sql('DELETE FROM #__bootcraft_modules WHERE module_id = 99999');

echo "JavaScript and permissions\n";

if ((int) value("SELECT COUNT(*) FROM #__users WHERE username = 'manager'") === 0) {
    exec(sprintf(
        'php %s user:add --username=manager --name=Manager --password=%s --email=m@example.test --usergroup=Manager -n',
        escapeshellarg("$directory/cli/joomla.php"),
        escapeshellarg($password)
    ));
}

$rules = ['core.manage' => [6 => 1], 'core.create' => [6 => 1], 'ai.connect' => [6 => 1]];
setRules('com_bootcraft', $rules);
$manager = new Browser($address);
$manager->logIn('manager', $password);
check('without permission, there is no link', !has($manager->get(LIST_VIEW), 'view=elements'));
$manager->get(ELEMENTS_VIEW);
$status = $manager->status;
$manager->get(ELEMENT_VIEW . 'price-list');
check('nor do the screens open', [$status, $manager->status] === [403, 403], "$status $manager->status");
$theirs = new App($base, 'Theirs');
$keys   = connect($theirs, $manager, 'pages:draft', true);
check('nor can the user allow it to an app', ($keys['scope'] ?? '') === 'pages:read pages:draft', json_encode($keys));
$token = $manager->token(LIST_VIEW);
$revision = (string) value('SELECT revision FROM #__bootcraft_elements');

foreach (['approve', 'discard', 'delete', 'export'] as $task) {
    $html = $manager->post(ELEMENTS_VIEW, [
        'task' => "element.$task", 'name' => 'price-list', 'revision' => $revision, $token => 1,
    ]);
    check("$task is refused", countElements() === 1 && !has($html, 'grid-template-columns')
        && (string) value('SELECT revision FROM #__bootcraft_elements') === $revision);
}

setRules('com_bootcraft', $rules + ['element.create' => [6 => 1]]);
connect($theirs, $manager, 'pages:draft', true);
$script = ['name' => 'clicker', 'script' => "document.body.dataset.clicker = 'yes </b>';"] + json_decode(str_replace(
    'custom-price-list',
    'custom-clicker',
    (string) json_encode($example)
), true);
$text   = $theirs->use('create_custom_element', $script)['refused'] ?? '';
check('JavaScript needs its own permission', has($text, 'permission Use Custom Code') && countElements() === 1, $text);
$theirs->use('create_custom_element', ['script' => ''] + $script);
check('without it, the element is saved', countElements() === 2);
press($manager, 'approve', 'clicker');
check('who may create may not approve', value(
    "SELECT approved FROM #__bootcraft_elements WHERE type = 'custom/clicker'"
) === null);
$html = press($manager, 'delete', 'price-list');
check('nor delete', countElements() === 2, messages($html));
press($manager, 'discard', 'clicker');
check('but discard a draft', countElements() === 1);
$app->use('create_custom_element', $script);
$isApproved = static fn (): bool => value(
    "SELECT approved FROM #__bootcraft_elements WHERE type = 'custom/clicker'"
) !== null;
setRules('com_bootcraft', $rules + ['element.approve' => [6 => 1]]);
$html = $manager->get(ELEMENT_VIEW . 'clicker');
check('without the permission, the button is missing', has($html, 'brings new JavaScript', 'You need the permission')
    && !has($html, 'element.approve'));
press($manager, 'approve', 'clicker');
check('and approving JavaScript is refused', !$isApproved());
setRules('com_bootcraft', $rules + ['element.approve' => [6 => 1], 'custom.code' => [6 => 1]]);
press($manager, 'approve', 'clicker');
check('with it, it works', $isApproved());
setRules('com_bootcraft', $rules);
$theirs->use('get_element_guide');
$text = $theirs->use('get_element_guide');
check('an app loses the tools with the permission', !isset($text['guide']), json_encode($text));
setRules('com_bootcraft', []);
$clicker = $app->use('create_page', ['title' => 'Clicker', 'elements' => [['type' => 'section', 'children' => [
    ['type' => 'custom/clicker', 'props' => ['items' => [['name' => 'A']]]],
]]]])['id'] ?? 0;
act($admin, 'publish', $clicker);
$html = $view($clicker);
check('visitors get the script', preg_match(
    '~<script type="module"[^>]*>document\.body\.dataset\.clicker = \'yes </b>\';</script>~',
    $html
) === 1, $html);
check('but not the preview, nor other pages', !has($visitor->get($canvas), 'dataset.clicker')
    && !has($view($id), 'dataset.clicker'));

echo "Export and import\n";
$file = press($admin, 'export', 'price-list');
check('an element can be exported', has($admin->headers, 'filename="price-list.element.json"')
    && (json_decode($file)->definition->version ?? 0) === 2, $admin->headers);
$upload = static fn (string $content): string => $admin->upload(ELEMENTS_VIEW, [
    'task' => 'element.import', $admin->token(ELEMENTS_VIEW) => 1,
], 'file', $content);
$html = press($admin, 'delete', 'price-list', ['revision' => str_repeat('0', 32)]);
check('deleting needs the right revision', countElements() === 2, messages($html));
press($admin, 'delete', 'price-list');
$html = $view($id);
check('without the element, the page still works', countElements() === 1 && $visitor->status === 200
    && !has($html, 'custom-price-list'));

foreach (
    [
        'no file of an element'  => ['{"a":1}', 'does not hold an element'],
        'one of another vendor'  => [str_replace('custom/price', 'example/price', $file), 'must start with custom/'],
        'CSS for the whole page' => [str_replace('.custom-price-list-items {', 'body {', $file), 'class of the'],
        'a script tag'           => [str_replace('"script": ""', '"script": "</script>"', $file), 'not contain'],
    ] as $what => [$content, $reason]
) {
    $text = str_replace('\/', '/', messages($upload($content)));
    check("$what is refused", countElements() === 1 && has($text, $reason), $text);
}

$upload($file);
check('an import is a draft', countElements() === 2 && !has($view($id), 'custom-price-list'));
$html = $upload($file);
check('a second one does not overwrite it', has(messages($html), 'There is a draft'), messages($html));
press($admin, 'approve', 'price-list');
check('after approval, the content of the page is back', has($view($id), str_replace('strong>', 'em>', $body)));

echo "A damaged element\n";
sql("UPDATE #__bootcraft_elements SET approved = '{' WHERE type = 'custom/clicker'");
check('its page still works', !has($view($clicker), 'custom-clicker') && $visitor->status === 200);
check('others do, too', has($view($id), 'custom-price-list'));
check('the administrator is told', has(
    str_replace('\/', '/', messages($admin->get(LIST_VIEW))),
    'The custom element custom/clicker has a mistake'
));
$html = $admin->get(ELEMENTS_VIEW);
preg_match('/name="name" value="clicker">\s*<input[^>]*name="revision" value="([0-9a-f]+)"/', $html, $revision);
$admin->post(ELEMENTS_VIEW, ['task' => 'element.delete', 'name' => 'clicker', 'revision' => $revision[1] ?? '',
    $admin->token(ELEMENTS_VIEW) => 1]);
check('and can delete it', countElements() === 1);

press($admin, 'delete', 'price-list');
setAccess(0);

check('', true);
