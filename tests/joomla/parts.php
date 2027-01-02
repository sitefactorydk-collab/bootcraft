<?php

/**
 * Tests headers and footers: the screens, the permission, where they appear, the editor, menus, other templates, and
 * what is left if something is switched off.
 *
 * install-cycle.sh runs this after modules.php. pages.php has made the user "manager". By hand, on a test site only:
 * php tests/joomla/parts.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

const PARTS = 'administrator/index.php?option=com_bootcraft&view=parts';
const PART = 'bootcraft-part';

/**
 * Sends the form for the settings. By default, it is a published header for every page of Cassiopeia.
 *
 * @param array<string, mixed> $fields What is different.
 */
function savePart(Browser $browser, int $id, array $fields, string $task = 'part.save', ?string $token = null): string
{
    $kind   = $fields['kind'] ?? 'header';
    $token ??= $browser->token('administrator/index.php?option=com_bootcraft&task=part.'
        . ($id ? "edit&id=$id" : "add&kind=$kind"));
    $base   = $id === 0 ? [
        'title' => 'Part', 'kind' => $kind, 'position' => $kind === 'header' ? 'topbar' : 'footer', 'published' => 1,
        'language' => '*', 'assignment' => 'all',
    ] : sql('SELECT title, position, published, language, assignment FROM #__bootcraft_parts WHERE id = ?', [$id])[0];

    return $browser->post("administrator/index.php?option=com_bootcraft&layout=edit&id=$id", [
        'jform' => $fields + $base + ['id' => $id], 'task' => $task, $token => 1,
    ]);
}

function newestPart(): int
{
    return (int) value('SELECT MAX(id) FROM #__bootcraft_parts');
}

function part(int $id, string $name): mixed
{
    return value("SELECT $name FROM #__bootcraft_parts WHERE id = ?", [$id]);
}

function openPart(Browser $browser, int $id): string
{
    return $browser->get(
        "administrator/index.php?option=com_bootcraft&task=part.edit&layout=builder&tmpl=component&id=$id"
    );
}

/**
 * Saves as the editor does.
 *
 * @param array<string, mixed>|null $options What the editor has got. By default, it is opened first.
 *
 * @return array{success: bool, message: ?string, data: ?array<string, mixed>}
 */
function saveLayout(Browser $browser, int $id, string $content, ?array $options = null): array
{
    $options ??= editorOptions(openPart($browser, $id));

    return callTask($browser, 'part.saveContent', $options['token'] ?? 'none', [
        'id' => $id, 'content' => $content, 'revision' => $options['revision'] ?? '',
    ]);
}

function closePart(Browser $browser, int $id): void
{
    $browser->post('administrator/index.php?option=com_bootcraft', [
        'task' => 'part.cancel', 'id' => $id, $browser->token(PARTS) => 1,
    ]);
}

function actOnPart(Browser $browser, string $task, int $id, ?string $token = null): string
{
    return $browser->post(PARTS, [
        'task' => "parts.$task", 'cid' => [$id], 'boxchecked' => 1, $token ?? $browser->token(PARTS) => 1,
    ]);
}

/**
 * Makes one with a heading that only it has.
 *
 * @param array<string, mixed> $fields
 */
function makePart(Browser $browser, string $word, array $fields): int
{
    savePart($browser, 0, ['title' => $word] + $fields);
    $id     = newestPart();
    $answer = saveLayout($browser, $id, title($word));
    closePart($browser, $id);
    check("\"$word\" is made", $answer['success'] && part($id, 'title') === $word, json_encode($answer));

    return $id;
}

function title(string $word): string
{
    return page(element('h1', 'heading', ['text' => "Title $word", 'level' => 2]));
}

function enable(string $element, string $type, int $isOn, string $folder = ''): void
{
    sql(
        'UPDATE #__extensions SET enabled = ? WHERE element = ? AND type = ? AND folder = ?',
        [$isOn, $element, $type, $folder]
    );
    clearCache();
}

/**
 * Adds a menu item without Joomla's form. It goes to the end of the menu.
 */
function addMenuItem(
    string $title,
    string $type,
    string $link,
    int $parent = 1,
    int $access = 1,
    string $params = '{}',
    string $menu = 'parts'
): int {
    $component = $type === 'component'
        ? (int) value("SELECT extension_id FROM #__extensions WHERE element = 'com_bootcraft'")
        : 0;
    $alias     = strtolower(str_replace(' ', '-', $title));
    $right     = (int) value('SELECT rgt FROM #__menu WHERE id = ?', [$parent]);
    $above     = sql('SELECT level, path FROM #__menu WHERE id = ?', [$parent])[0];
    sql('UPDATE #__menu SET rgt = rgt + 2 WHERE rgt >= ?', [$right]);
    sql('UPDATE #__menu SET lft = lft + 2 WHERE lft > ?', [$right]);
    sql(
        'INSERT INTO #__menu (menutype, title, alias, note, path, link, type, published, parent_id, level,'
        . ' component_id, browserNav, access, img, template_style_id, params, lft, rgt, home, language, client_id)'
        . " VALUES (?, ?, ?, '', ?, ?, ?, 1, ?, ?, ?, 0, ?, '', 0, ?, ?, ?, 0, '*', 0)",
        [
            $menu, $title, $alias, $parent === 1 ? $alias : "{$above['path']}/$alias", $link, $type, $parent,
            (int) $above['level'] + 1, $component, $access, $params, $right, $right + 1,
        ]
    );

    return (int) value('SELECT MAX(id) FROM #__menu');
}

/**
 * The part of the page that belongs to us.
 */
function shown(string $html): string
{
    return implode("\n", array_map(
        static fn (string $piece): string => strstr($piece, '</section>', true) ?: $piece,
        array_slice(explode(PART, strstr($html, '<body') ?: ''), 1)
    ));
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$manager = new Browser($address);
$visitor = new Browser($address);
$group   = (int) value(
    "SELECT group_id FROM #__user_usergroup_map JOIN #__users ON id = user_id WHERE username = 'manager'"
);
setRules('com_bootcraft', ['core.manage' => [$group => 1]]);
clearCache();
$admin->logIn('admin', $password);
$manager->logIn('manager', $password);
$modules = (int) value('SELECT COUNT(*) FROM #__modules');

echo "Headers and footers: the permission\n";
check('the list of pages leads to them', has($admin->get(LIST_VIEW), 'view=parts'));
check('but not without the permission', !has($manager->get(LIST_VIEW), 'view=parts') && $manager->status === 200);
$manager->get(PARTS);
check('the screen is refused, too', $manager->status === 403, (string) $manager->status);
$html = $manager->get('administrator/index.php?option=com_bootcraft&task=part.add&kind=header');
check('a new one cannot be opened', !has($html, 'id="part-form"'));
savePart($manager, 0, [], 'part.save', $manager->token(LIST_VIEW));
check('or saved', value('SELECT COUNT(*) FROM #__bootcraft_parts') == 0);

echo "A new header\n";
$html = $admin->get(PARTS);
check('the empty list says what they are for', has($html, 'There are no headers and footers yet', 'kind=footer'));
$html = $admin->get('administrator/index.php?option=com_bootcraft&task=part.add&kind=footer');
check('the button knows which one', has($html, 'New Footer') && !has($html, 'New Header'));
check('the usual position of Cassiopeia is chosen', preg_match('/value="footer"\s+selected/', $html) === 1);
$html = $admin->get('administrator/index.php?option=com_bootcraft&task=part.add&kind=header');
check('also for a header', preg_match('/value="topbar"\s+selected/', $html) === 1);
check('our own position is there', has($html, 'value="bootcraft-header"'));
$before = value('SELECT COUNT(*) FROM #__bootcraft_parts');

foreach (
    [
        'without a title'           => ['title' => ' '],
        'without a position'        => ['position' => ''],
        'with a damaged position'   => ['position' => 'top"><b>'],
        'without menu items'        => ['assignment' => 'selected'],
        'with an unknown rule'      => ['assignment' => 'never'],
        'of an unknown kind'        => ['kind' => 'sidebar'],
    ] as $what => $fields
) {
    savePart($admin, 0, $fields);
    check("none is saved $what", value('SELECT COUNT(*) FROM #__bootcraft_parts') == $before);
}

savePart($admin, 0, [], 'part.save', 'none');
check('nor without a form token', value('SELECT COUNT(*) FROM #__bootcraft_parts') == $before);
$html    = savePart($admin, 0, ['title' => 'Everywhere', 'content' => 'BAD'], 'part.build');
$id      = newestPart();
$options = editorOptions($html);
check('the button saves it and opens the editor', ($options['kind'] ?? '') === 'part' && $options['id'] === $id);
check('it begins with a logo and the main menu', has(editorPage($html), '"type":"logo"', '"menu":"mainmenu"'));
check('the editor knows the menus', in_array('mainmenu', array_column($options['navigation']['menus'], 'name'), true)
    && $options['navigation']['home'] !== '', json_encode($options['navigation'] ?? null));
check('and their entries', has(json_encode($options['navigation']['menus']), '"title":"Home"'));
$html = $visitor->get('index.php');
check('visitors see it', has(shown($html), 'bootcraft-logo', '>Home</a>', 'aria-current="page"'), shown($html));
check('with its files', has($html, 'com_bootcraft/css/menu', 'com_bootcraft/js/menu', 'com_bootcraft/css/logo'));
check('there is no module in the database', value('SELECT COUNT(*) FROM #__modules') == $modules);

echo "The editor\n";
$answer = saveLayout($admin, $id, title('ONE'), $options);
check('it is saved', $answer['success'], json_encode($answer));
check('visitors see it', has(shown($visitor->get('index.php')), 'Title ONE'));
$answer = saveLayout($admin, $id, title('TWO'), $options);
check('an old window cannot overwrite it', !$answer['success'] && isset($answer['data']['conflict']['stored'])
    && has(part($id, 'content'), 'ONE'), json_encode($answer));
$answer = saveLayout($admin, $id, title('TWO'));
check('a new one can', $answer['success'], json_encode($answer));
$token    = editorOptions(openPart($admin, $id))['token'];
$versions = callTask($admin, 'part.versions', $token, ['id' => $id])['data']['versions'] ?? [];
check('all are versions, also the beginning', count($versions) === 3 && $versions[0]['isCurrent'], json_encode(
    $versions
));
$answer = callTask($admin, 'part.version', $token, ['id' => $id, 'version' => $versions[1]['id'] ?? 0]);
check('an older one can be read', has($answer['data']['html'] ?? '', 'Title ONE'), json_encode($answer));
$answer = saveLayout($admin, $id, page(element('x1', 'vendor/unknown')));
check('unknown elements are refused', !$answer['success'] && has(part($id, 'content'), 'TWO'), json_encode($answer));
$answer = callTask($admin, 'part.saveContent', 'none', ['id' => $id, 'content' => title('BAD'), 'revision' => '']);
check('a form token is needed', !$answer['success'] && has(part($id, 'content'), 'TWO'));
$answer = callTask($manager, 'part.saveContent', $manager->token(LIST_VIEW), [
    'id' => $id, 'content' => title('BAD'), 'revision' => hash('xxh128', part($id, 'content')),
]);
check('and the permission', !$answer['success'] && has(part($id, 'content'), 'TWO'), json_encode($answer));
$answer = callTask($manager, 'part.versions', $manager->token(LIST_VIEW), ['id' => $id]);
check('also for versions', !$answer['success'], json_encode($answer));
closePart($admin, $id);
check('closing releases it', part($id, 'checked_out') === null);
savePart($admin, $id, ['title' => 'Everywhere', 'kind' => 'footer', 'content' => title('BAD')]);
check('the settings change neither the content nor the kind', has(part($id, 'content'), 'TWO')
    && part($id, 'kind') === 'header');
setRules('com_bootcraft', ['core.manage' => [$group => 1], 'part.edit' => [$group => 1]]);
clearCache();
check('with the permission, others can use the screen', has($manager->get(PARTS), 'Everywhere'));
openPart($admin, $id);
check('they have to wait until it is closed', !has(openPart($manager, $id), 'id="bootcraft-editor"'));
savePart($manager, $id, ['title' => 'BAD'], 'part.save', $manager->token(PARTS));
check('and cannot save in the meantime', part($id, 'title') === 'Everywhere');
closePart($admin, $id);
$answer = saveLayout($manager, $id, page(element('r1', 'html', ['code' => '<i>RAW</i>', 'askFirst' => false])));
check('raw HTML needs its own', !$answer['success'] && !has(part($id, 'content'), 'RAW'), json_encode($answer));
closePart($manager, $id);

echo "Where they appear\n";
save($admin, 0, ['title' => 'Place', 'alias' => 'place', 'content' => title('PAGE')]);
$page = newest();
sql("INSERT INTO #__menu_types (asset_id, menutype, title, description, client_id)"
    . " VALUES (0, 'parts', 'Parts', '', 0)");
$link   = "index.php?option=com_bootcraft&view=page&id=$page";
$first  = addMenuItem('First place', 'component', $link);
$second = addMenuItem('Second place', 'component', $link);
clearCache();
$on       = static fn (int $item): string => shown($visitor->get("$link&Itemid=$item"));
$selected = makePart($admin, 'SELECTED', ['assignment' => 'selected', 'menu_items' => [$first]]);
$except   = makePart($admin, 'FOOTER', ['kind' => 'footer', 'assignment' => 'except', 'menu_items' => [$first]]);
check('the list says where', has($admin->get(PARTS), 'On one menu item', 'On all pages except one menu item'));
check('the page is there', has($visitor->get("$link&Itemid=$first"), 'Title PAGE'));
check('a menu item gets its own header, and only that', has($on($first), 'SELECTED') && !has($on($first), 'TWO'));
check('others get the one for everywhere', has($on($second), 'TWO') && !has($on($second), 'SELECTED'));
check('a footer is left out where it does not belong', !has($on($first), 'FOOTER') && has($on($second), 'FOOTER'));
$html = $visitor->get('index.php/there-is-no-such-page');
check('an error page works', $visitor->status === 404 && !has($html, 'SELECTED'), (string) $visitor->status);
check('and has the footer, whose position it has', has($html, 'Title FOOTER'));
saveLayout($admin, $selected, '{"schemaVersion":2,"root":[]}');
closePart($admin, $selected);
$html = $visitor->get("$link&Itemid=$first");
check('an empty header hides the other one', shown($html) === '' && !has($html, 'container-topbar'), shown($html));
actOnPart($admin, 'unpublish', $selected);
check('one that is not published does not count', has($on($first), 'TWO'));
actOnPart($admin, 'publish', $selected, 'none');
check('changing that needs a form token', part($selected, 'published') == 0);
check('a feed has none', !has($visitor->get('index.php?format=feed&type=rss'), PART) && $visitor->status === 200);
check('nor the page alone', !has($visitor->get("$link&tmpl=component"), PART));
check('nor the administration', !has($admin->get('administrator/index.php'), PART));

echo "The place for the editor\n";
$around = static function (int $part) use ($admin): string {
    $options = editorOptions(openPart($admin, $part));
    closePart($admin, $part);

    return ltrim((string) ($options['aroundUrl'] ?? ''), '/');
};
$place  = 'data-bootcraft-place';
$to     = $around($id);
$html   = $visitor->get($to);
check('the editor gets a real page with an empty place for the header', substr_count($html, $place) === 1
    && !has($html, 'Title TWO') && $visitor->status === 200, $to);
check('in the position of the template', preg_match('~container-topbar">\s*<!-- -->\s*<div class="[^"]*'
    . "bootcraft-part\" $place=\"\">\\s*</div>~", $html) === 1, $html);
check('with the files of every element', has($html, 'com_bootcraft/css/card', 'com_bootcraft/css/menu'));
check('and the footer as usual', has($html, 'Title FOOTER'));
check('nobody gets it without the right key', !has($visitor->get(substr($to, 0, -1) . 'x'), $place)
    && !has($visitor->get(str_replace("bootcraft_place=$id", "bootcraft_place=$except", $to)), $place)
    && !has($visitor->get("index.php?bootcraft_place=$id"), $place) && has($visitor->get("index.php"), 'Title TWO'));
$to = $around($selected);
check('a header for certain menu items is shown on the first of them', has($to, 'first-place')
    && has($visitor->get($to), $place, 'Title PAGE'), $to);
$to = $around($except);
check('a footer for all others is shown somewhere else', $to !== '' && !has($to, 'first-place')
    && has($visitor->get($to), $place), $to);
sql('UPDATE #__bootcraft_parts SET published = 0 WHERE id = ?', [$id]);
check('also if it is not published', has($visitor->get($around($id)), $place));
sql('UPDATE #__bootcraft_parts SET published = 1 WHERE id = ?', [$id]);
sql("UPDATE #__bootcraft_parts SET menu_items = '[999999]' WHERE id = ?", [$selected]);
check('without a page, there is no address', $around($selected) === '');
sql('UPDATE #__bootcraft_parts SET menu_items = ? WHERE id = ?', ["[$first]", $selected]);

echo "With URL rewriting, as most websites have it\n";
$rewrite = static function (bool $isOn) use ($directory): void {
    shell_exec('php ' . escapeshellarg("$directory/cli/joomla.php") . ' config:set sef_rewrite='
        . ($isOn ? 'true' : 'false') . ' --no-interaction 2>&1');
    // PHP keeps the old file for up to two seconds.
    sleep(3);
};
$rewrite(true);
$html    = openPart($admin, $id);
$options = editorOptions($html);
closePart($admin, $id);
$home = array_column($options['navigation']['menus'], 'entries', 'name')['mainmenu'][0]['url'] ?? null;
check('the home page has an address in the editor', $options['navigation']['home'] === '/' && $home === '/');
$to = (string) $options['aroundUrl'];
check('the editor gets its page', str_starts_with($to, '/?') && has($visitor->get(ltrim($to, '/')), $place), $to);
$to = $around($selected);
check('also another one', str_starts_with($to, 'first-place?') && has($visitor->get($to), $place), $to);
$rewrite(false);

echo "Staying at the top\n";
check('a header scrolls away by default', part($id, 'sticky') === 'never'
    && !has($visitor->get('index.php'), 'bootcraft-sticky', 'js/sticky'));
savePart($admin, $id, ['sticky' => 'large']);
$html = $visitor->get('index.php');
check('the setting changes that', part($id, 'sticky') === 'large' && has(
    $html,
    'bootcraft-sticky" data-bootcraft-sticky="large">',
    '<div class="bootcraft-sticky-content">',
    'com_bootcraft/css/sticky',
    'com_bootcraft/js/sticky'
), $html);
savePart($admin, $id, ['sticky' => 'sometimes']);
check('other values are refused', part($id, 'sticky') === 'large');
closePart($admin, $id);
$html = $admin->get("administrator/index.php?option=com_bootcraft&task=part.edit&id=$except");
check('a footer does not have it', !has($html, 'jform[sticky]') && has($html, 'jform[position]'));
savePart($admin, $except, ['kind' => 'footer', 'sticky' => 'always']);
check('not even if somebody sends it', part($except, 'sticky') === 'never');
sql('ALTER TABLE #__bootcraft_parts RENAME COLUMN sticky TO away');
$html = $visitor->get('index.php');
check('without its column, the header is still there', has($html, 'Title TWO') && !has($html, 'bootcraft-sticky'));
sql('ALTER TABLE #__bootcraft_parts RENAME COLUMN away TO sticky');
savePart($admin, $id, ['sticky' => 'never']);

echo "Positions\n";

foreach (['below-top', 'menu', 'sidebar-right', 'bottom-a', 'debug'] as $position) {
    sql('UPDATE #__bootcraft_parts SET position = ? WHERE id = ?', [$position, $id]);
    $html = $visitor->get('index.php');
    check("$position, without a frame around it", substr_count($html, 'Title TWO') === 1
        && preg_match('/card-body">\s*(<!--.*?-->\s*)?<div class="com-bootcraft-page/', $html) === 0);
}

sql("UPDATE #__bootcraft_parts SET position = 'topbar' WHERE id = ?", [$id]);
$html = $admin->get('index.php');
check('administrators get no button for a module that does not exist', !has($html, 'view=modules&id=0'));
$signed = new Browser($address);
preg_match('/name="([0-9a-f]{32})" value="1"/', $signed->get('index.php'), $match);
$html = $signed->post('index.php', [
    'username' => 'admin', 'password' => $password, 'option' => 'com_users', 'task' => 'user.login',
    $match[1] ?? '' => 1,
]);
check('also when they are logged in on the website', has($html, 'jmodedit', 'Title TWO')
    && !has($html, 'view=modules&id=0', 'task=module.edit&id=0') && !has($html, 'id="tip-0"'));

echo "Menus\n";
$parent  = addMenuItem('Parent & <b>', 'url', '#');
$below   = addMenuItem('Below', 'url', 'https://example.com/?a=1&b=2', $parent);
$heading = addMenuItem('Only a heading', 'heading', '');
addMenuItem('For members', 'url', '/members', 1, 2);
$hidden  = addMenuItem('Left out', 'url', '/out', 1, 1, '{"menu_show":0}');
addMenuItem('Below left out', 'url', '/out/below', $hidden);
addMenuItem('Same place', 'alias', 'index.php?Itemid=', 1, 1, json_encode(['aliasoptions' => $second]));
addMenuItem('Not safe', 'url', 'javascript:alert(1)');
clearCache();
$answer = saveLayout($admin, $id, page(element('m1', 'menu', ['menu' => 'parts']), element('l1', 'logo')));
closePart($admin, $id);
check('a menu is saved', $answer['success'], json_encode($answer));
$html = $on($second);
check('it has the entries', has($html, '>First place</a>', '>Second place</a>', 'Only a heading'), $html);
check('with readable addresses', has($html, 'href="/index.php/first-place"'), $html);
check('the page itself is marked, also as an alias', substr_count($html, 'aria-current="page"') === 2);
check('titles are escaped', has($html, 'Parent &amp; &lt;b&gt;<span'), $html);
check('submenus are below a button', has(
    $html,
    "aria-controls=\"bootcraft-p$id-m1-menu-2\"",
    "id=\"bootcraft-p$id-m1-menu-2\"",
    'href="https://example.com/?a=1&amp;b=2"'
), $html);
check('hidden entries and those for members are left out', !has($html, 'Left out') && !has($html, 'For members'));
check('also what is below them', !has($html, 'Below left out'));
check('a dangerous address is no link', has($html, 'Not safe') && !has($html, 'javascript:'));
check('the logo leads home', preg_match('~class="bootcraft-logo-link" href="/(index.php/?)?"~', $html) === 1, $html);
check('members see more', has(shown($signed->get("$link&Itemid=$second")), 'For members'));
$options = editorOptions(openPart($admin, $id));
closePart($admin, $id);
$entries = json_encode($options['navigation']['menus']);
check('the editor leaves out the same', has($entries, 'Second place', 'Only a heading') && !has($entries, 'Left out'));
save($admin, $page, [
    'title' => 'Place', 'alias' => 'place', 'content' => page(element('m1', 'menu', ['menu' => 'parts'])),
]);
$html = $visitor->get("$link&Itemid=$second");
preg_match_all('/\sid="(bootcraft-[^"]+)"/', $html, $ids);
check('a page can have a menu, too, and no id is there twice', count($ids[1]) >= 4
    && count($ids[1]) === count(array_unique($ids[1])), json_encode($ids[1]));

echo "A simple template\n";
$folder = "$directory/templates/partstest";
mkdir($folder);

foreach (glob(FIXTURES . '/template/*') ?: [] as $file) {
    copy($file, "$folder/" . basename($file));
}

sql("INSERT INTO #__extensions (name, type, element, folder, client_id, enabled, access, protected, locked,"
    . " manifest_cache, params, custom_data)"
    . " VALUES ('partstest', 'template', 'partstest', '', 0, 1, 1, 0, 0, '{}', '{}', '')");
sql('UPDATE #__template_styles SET home = ? WHERE client_id = 0 AND home = ?', ['x', '1']);
sql("INSERT INTO #__template_styles (template, client_id, home, title, inheritable, params)"
    . " VALUES ('partstest', 0, '1', 'Parts', 0, '{}')");
sql("UPDATE #__bootcraft_parts SET position = IF(kind = 'header', 'bootcraft-header', 'bootcraft-footer')");
clearCache();
$html = $visitor->get("$link&Itemid=$second");
check('header and footer are there, as such', preg_match(
    '~<header class="[^"]*bootcraft-part">.*First place.*</header>.*<main>.*</main>.*<footer class="[^"]*'
    . 'bootcraft-part">.*Title FOOTER.*</footer>~s',
    $html
) === 1, $html);
check('with Bootstrap and their own styles', has(strstr($html, '</head>', true), 'bootstrap', 'css/menu'));
$html = $admin->get('administrator/index.php?option=com_bootcraft&task=part.add&kind=header');
check('a new one begins with the position for it', preg_match('/value="bootcraft-header"\s+selected/', $html) === 1);
enable('com_bootcraft', 'component', 0);
$html = $visitor->get('index.php');
check('it works without the component', $visitor->status === 200 && has($html, '<main>') && !has($html, PART));
enable('com_bootcraft', 'component', 1);
sql("DELETE FROM #__template_styles WHERE template = 'partstest'");
sql("DELETE FROM #__extensions WHERE element = 'partstest'");
sql('UPDATE #__template_styles SET home = ? WHERE client_id = 0 AND home = ?', ['1', 'x']);
array_map('unlink', glob("$folder/*") ?: []);
rmdir($folder);
sql("UPDATE #__bootcraft_parts SET position = IF(kind = 'header', 'topbar', 'footer')");
clearCache();

echo "If something is missing\n";
saveLayout($admin, $id, title('TWO'));
closePart($admin, $id);

foreach ([['com_bootcraft', 'component', ''], ['bootcraft', 'plugin', 'system']] as [$element, $type, $group_]) {
    enable($element, $type, 0, $group_);
    $html = $visitor->get('index.php');
    check("without the $type, only they are missing", $visitor->status === 200 && has($html, 'container-header')
        && !has($html, PART) && !has($html, 'container-topbar'));
    enable($element, $type, 1, $group_);
}

check('afterwards, they are back', has(shown($visitor->get('index.php')), 'TWO', 'FOOTER'));
sql('RENAME TABLE #__bootcraft_parts TO #__bootcraft_away');
$html = $visitor->get('index.php');
check('without the table, the website works', $visitor->status === 200 && has($html, 'container-header'));
sql('RENAME TABLE #__bootcraft_away TO #__bootcraft_parts');
sql('UPDATE #__bootcraft_parts SET content = ? WHERE id = ?', ['{"broken', $id]);
$html = $visitor->get('index.php');
check('a damaged one is left out', $visitor->status === 200 && !has($html, 'container-topbar')
    && has($html, 'Title FOOTER'));
$html = openPart($admin, $id);
check('the editor says so', has($html, 'is damaged and cannot be opened', 'Start with an empty page'));
$html   = $admin->get(
    "administrator/index.php?option=com_bootcraft&view=part&layout=builder&tmpl=component&id=$id&empty=1"
);
$answer = saveLayout($admin, $id, title('AGAIN'), editorOptions($html));
check('and it can be replaced', $answer['success'] && has($visitor->get('index.php'), 'Title AGAIN'));
closePart($admin, $id);

echo "Deleting\n";
actOnPart($admin, 'delete', $id);
check('only from the trash', part($id, 'title') !== null);

foreach ([$id, $selected, $except] as $one) {
    actOnPart($admin, 'trash', $one);
}

check('the trash hides them from visitors', !has($visitor->get('index.php'), PART));
$admin->get(PARTS . '&filter[published]=-2');

foreach ([$id, $selected, $except] as $one) {
    actOnPart($admin, 'delete', $one);
}

$admin->get(PARTS . '&filter[published]=');
check('they are gone', value('SELECT COUNT(*) FROM #__bootcraft_parts') == 0);
check('with all versions', value("SELECT COUNT(*) FROM #__history WHERE item_id LIKE 'com_bootcraft.part.%'") == 0);
sql("DELETE FROM #__menu WHERE menutype = 'parts'");
sql("DELETE FROM #__menu_types WHERE menutype = 'parts'");
act($admin, 'trash', $page);
act($admin, 'delete', $page);
clearCache();

check('', true);
