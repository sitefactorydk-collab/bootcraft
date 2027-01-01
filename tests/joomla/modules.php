<?php

/**
 * Tests the module that shows a layout in any position of the template: the editor, visitors, permissions, copies,
 * several layouts on one page, and what is left if something is switched off.
 *
 * install-cycle.sh runs this after articles.php. pages.php has made the user "manager". By hand, on a test site only:
 * php tests/joomla/modules.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

const MODULES = 'administrator/index.php?option=com_modules&view=modules&client_id=0';
const MODULE_MARK = 'mod-bootcraft';

/**
 * Sends Joomla's form for a module of ours. It is for everybody and on every page.
 *
 * @param array<string, mixed> $fields What is different.
 * @param array<string, mixed> $more   Next to the fields of the form.
 */
function saveModule(Browser $browser, int $id, array $fields, string $task = 'module.save', array $more = []): string
{
    $type  = value("SELECT extension_id FROM #__extensions WHERE element = 'mod_bootcraft'");
    $token = $browser->token('administrator/index.php?option=com_modules&client_id=0&task=module.'
        . ($id ? "edit&id=$id" : "add&eid=$type"));
    $base  = $id === 0 ? ['title' => 'Module', 'position' => 'sidebar-right', 'published' => 1]
        : sql('SELECT title, position, published FROM #__modules WHERE id = ?', [$id])[0];

    return $browser->post("administrator/index.php?option=com_modules&layout=edit&client_id=0&id=$id", [
        'jform' => $fields + $base + [
            'id' => $id, 'module' => 'mod_bootcraft', 'client_id' => 0, 'access' => 1, 'language' => '*',
            'showtitle' => 1, 'assignment' => 0, 'params' => ['layout' => '_:default'],
        ],
        'task'  => $task,
        $token  => 1,
    ] + $more);
}

/**
 * What the button in the form sends with it.
 *
 * @return array<string, string>
 */
function withOpen(int $id = 0): array
{
    $next = 'index.php?option=com_bootcraft&task=module.edit' . ($id > 0 ? "&id=$id" : '');

    return ['bootcraft_action' => 'open', 'return' => base64_encode($next)];
}

function newestModule(): int
{
    return (int) value('SELECT MAX(id) FROM #__modules');
}

function openModule(Browser $browser, int $id): string
{
    return $browser->get("administrator/index.php?option=com_bootcraft&task=module.edit&id=$id");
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
    $options ??= editorOptions(openModule($browser, $id));

    return callTask($browser, 'module.saveContent', $options['token'] ?? 'none', [
        'id' => $id, 'content' => $content, 'revision' => $options['revision'] ?? '',
    ]);
}

function closeModule(Browser $browser, int $id): void
{
    $browser->post('administrator/index.php?option=com_bootcraft', [
        'task' => 'module.cancel', 'id' => $id, $browser->token(MODULES) => 1,
    ]);
}

function layoutOf(int $id): ?string
{
    return value('SELECT content FROM #__bootcraft_modules WHERE module_id = ?', [$id]);
}

function historyOf(int $id): int
{
    return (int) value('SELECT COUNT(*) FROM #__history WHERE item_id = ?', ["com_bootcraft.module.$id"]);
}

/**
 * Uses a button of Joomla's list of modules.
 *
 * @param array<string, mixed> $more
 */
function actOnModule(Browser $browser, string $task, int $id, array $more = []): string
{
    return $browser->post(MODULES, [
        'task' => $task, 'cid' => [$id], 'boxchecked' => 1, $browser->token(MODULES) => 1,
    ] + $more);
}

function enable(string $element, string $type, int $isOn, string $folder = ''): void
{
    sql(
        'UPDATE #__extensions SET enabled = ? WHERE element = ? AND type = ? AND folder = ?',
        [$isOn, $element, $type, $folder]
    );
    clearCache();
}

function setCaching(int $level): void
{
    global $directory;

    $file = "$directory/configuration.php";
    chmod($file, 0644);
    file_put_contents($file, preg_replace(
        '/\$caching = [^;]*;/',
        "\$caching = $level;",
        (string) file_get_contents($file)
    ));
    // The web server may have kept the old file.
    sleep(3);
    clearCache();
}

/**
 * Every id in the HTML that is there more than once.
 *
 * @return string[]
 */
function repeatedIds(string $html): array
{
    preg_match_all('/\sid="(bootcraft-[^"]+)"/', $html, $ids);

    return array_keys(array_filter(array_count_values($ids[1]), static fn (int $count): bool => $count > 1));
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$other   = new Browser($address);
$manager = new Browser($address);
$visitor = new Browser($address);
$group   = (int) value(
    "SELECT group_id FROM #__user_usergroup_map JOIN #__users ON id = user_id WHERE username = 'manager'"
);
$rules   = value("SELECT rules FROM #__assets WHERE name = 'com_modules'");
setRules('com_bootcraft', ['core.manage' => [$group => 1]]);
$admin->logIn('admin', $password);
$other->logIn('admin', $password);
$manager->logIn('manager', $password);

$layout = static fn (string $word): string => page(
    ['styles' => ['textColor' => ['base' => '#0b6b61']]]
        + element('h1', 'heading', ['text' => "Title $word", 'level' => 2]),
    element('a1', 'accordion', [], [
        element('a2', 'accordion-item', ['title' => "Closed $word", 'open' => false], [
            element('t2', 'text', ['content' => "<p>Inside is hidden$word.</p>"]),
        ]),
    ]),
);

echo "Modules: a new one\n";
$html = $admin->get('administrator/index.php?option=com_modules&view=select&client_id=0');
check('it can be chosen, and says what it is for', has($html, 'in any position of the template'));
$type = value("SELECT extension_id FROM #__extensions WHERE element = 'mod_bootcraft'");
$html = $admin->get("administrator/index.php?option=com_modules&client_id=0&task=module.add&eid=$type");
check('its form has a button for the editor', has($html, 'data-bootcraft-open="module"', 'Edit with Bootcraft'));
check('and the fields of other modules', has($html, 'value="_:default"', 'name="jform[params][moduleclass_sfx]"'));
$html = saveModule($admin, 0, ['title' => 'Shown title'], 'module.save', withOpen());
$id   = newestModule();
check(
    'the button saves it and opens the editor',
    value('SELECT title FROM #__modules WHERE id = ?', [$id])
    === 'Shown title' && (editorOptions($html)['kind'] ?? '') === 'module' && editorOptions($html)['id'] === $id,
    messages($html)
);
check('with an empty page', editorPage($html) === '{"schemaVersion":2,"root":[]}', editorPage($html));
check('without custom fields', !array_key_exists('fields', editorOptions($html)));
$html = $visitor->get('index.php');
check('visitors see nothing of it, not even its title', $visitor->status === 200
    && !has($html, 'Shown title') && !has($html, MODULE_MARK));

echo "Saving a layout\n";
$options = editorOptions(openModule($admin, $id));
$answer  = saveLayout($admin, $id, $layout('ONE'), $options);
check('it is saved', $answer['success'], json_encode($answer));
$html = $visitor->get('index.php');
check('visitors see it with the title of the module', has($html, MODULE_MARK, 'Title ONE', 'hiddenONE', 'Shown title'));
check('with its styles', has($html, ".bootcraft-style-m$id-h1.bootcraft-style-m$id-h1{color:#0b6b61;}"));
check('and the files of its elements', has($html, 'com_bootcraft/css/accordion', 'bootstrap/js/collapse'));
check('Bootstrap is not loaded twice', substr_count($html, 'bootstrap.min.css') === 0);
setOption('always');
check('unless the options say so', has($visitor->get('index.php'), 'bootstrap.min.css'));
setOption('auto');
$answer = saveLayout($admin, $id, $layout('TWO'), $options);
check('an old window cannot overwrite it', !$answer['success'] && isset($answer['data']['conflict']['stored'])
    && has(layoutOf($id), 'ONE'), json_encode($answer));
$answer = saveLayout($admin, $id, $layout('TWO'));
check('a new one can', $answer['success'] && has($visitor->get('index.php'), 'Title TWO'), json_encode($answer));
$token    = editorOptions(openModule($admin, $id))['token'];
$versions = callTask($admin, 'module.versions', $token, ['id' => $id])['data']['versions'] ?? [];
check('both are versions', count($versions) === 2 && $versions[0]['isCurrent'], json_encode($versions));
$answer = callTask($admin, 'module.version', $token, ['id' => $id, 'version' => $versions[1]['id'] ?? 0]);
check('an older one can be read', has($answer['data']['html'] ?? '', 'Title ONE'), json_encode($answer));
$answer = saveLayout($admin, $id, page(element('x1', 'vendor/unknown')));
check('unknown elements are refused', !$answer['success'] && has(layoutOf($id), 'TWO'), json_encode($answer));
$answer = callTask($admin, 'module.saveContent', 'none', ['id' => $id, 'content' => $layout('BAD'), 'revision' => '']);
check('a form token is needed', !$answer['success'] && has(layoutOf($id), 'TWO'));

echo "Permissions\n";
$html = openModule($manager, $id);
check('somebody else has to wait until it is closed', !has($html, 'bootcraft-editor'));
closeModule($admin, $id);
check('closing releases it', value('SELECT checked_out FROM #__modules WHERE id = ?', [$id]) === null);
setRules('com_modules', ['core.manage' => [$group => 1], 'core.edit' => [$group => 0]]);
check('without the permission to edit it, it does not open', !has(openModule($manager, $id), 'bootcraft-editor'));
setRules('com_modules', ['core.manage' => [$group => 0], 'core.edit' => [$group => 1]]);
check('nor without the one for modules', !has(openModule($manager, $id), 'bootcraft-editor'));
setRules('com_modules', [
    'core.manage' => [$group => 1], 'core.edit' => [$group => 1], 'core.create' => [$group => 1],
]);
$answer = saveLayout($manager, $id, $layout('THREE'));
check('with both, it can be saved', $answer['success'] && has(layoutOf($id), 'THREE'), json_encode($answer));
$raw    = page(element('r1', 'html', ['code' => '<i>RAW</i>', 'askFirst' => false]));
$answer = saveLayout($manager, $id, $raw);
check('raw HTML needs its permission', !$answer['success'] && !has(layoutOf($id), 'RAW'), json_encode($answer));
closeModule($manager, $id);
$custom = (int) value("SELECT id FROM #__modules WHERE module = 'mod_login' AND client_id = 0");
check('other modules do not open', $custom > 0 && !has(openModule($admin, $custom), 'bootcraft-editor'));
check('visitors get the login', has(openModule($visitor, $id), 'passwd'));
setRules('com_bootcraft', ['core.manage' => []]);
$html = $manager->get("administrator/index.php?option=com_modules&task=module.edit&id=$id");
check('without the permission for the component, the form says why', !has($html, 'data-bootcraft-open')
    && has($html, 'You do not have the permission to use Bootcraft'));
$manager->post('administrator/index.php?option=com_modules&layout=edit&id=' . $id, [
    'task' => 'module.cancel', $manager->token(MODULES) => 1,
]);
setRules('com_bootcraft', ['core.manage' => [$group => 1]]);
sql('UPDATE #__modules SET checked_out = NULL, checked_out_time = NULL');

echo "Copies\n";
$before = layoutOf($id);
$copies = [];
saveModule($admin, $id, ['title' => 'Save as copy'], 'module.save2copy');
$copies['Save as Copy'] = newestModule();
sql('UPDATE #__modules SET checked_out = NULL, checked_out_time = NULL');
actOnModule($admin, 'modules.duplicate', $id);
$copies['Duplicate'] = newestModule();
actOnModule($admin, 'module.batch', $id, ['batch' => ['position_id' => 'bottom-a', 'move_copy' => 'c']]);
$copies['the batch'] = newestModule();
check('there are three', count(array_unique([$id, ...$copies])) === 4, json_encode($copies));

foreach ($copies as $name => $copy) {
    check("$name copies the layout", layoutOf($copy) === $before && historyOf($copy) === 1, (string) layoutOf($copy));
}

$count = (int) value('SELECT COUNT(*) FROM #__bootcraft_modules');
saveModule($admin, $id, ['title' => 'Shown title']);
check('saving the form copies nothing and changes no layout', layoutOf($id) === $before
    && (int) value('SELECT COUNT(*) FROM #__bootcraft_modules') === $count);
saveLayout($admin, $copies['Duplicate'], $layout('COPY'));
closeModule($admin, $copies['Duplicate']);
check('a copy can be changed on its own', layoutOf($id) === $before);
saveLayout($admin, $id, $raw);
closeModule($admin, $id);
$html   = actOnModule($manager, 'modules.duplicate', $id);
$locked = newestModule();
check('without the permission for raw HTML, the copy is empty', $locked !== $copies['the batch']
    && layoutOf($locked) === null && has($html, 'The copy of the module is empty'), messages($html));
saveLayout($admin, $id, $layout('ONE'));
closeModule($admin, $id);
// Joomla does not check the original, because it only copies what the form sends.
setRules("com_modules.module.$id", ['core.edit' => [$group => 0]]);
clearCache();
saveModule($manager, $id, ['title' => 'Read by a trick'], 'module.save2copy');
$trick = newestModule();
check('who may not edit a module cannot get its layout as a copy', $trick > $locked && layoutOf($trick) === null);
actOnModule($manager, 'modules.duplicate', $id);
$tricks = newestModule();
check('nor in the list', $tricks > $trick && layoutOf($tricks) === null);
sql('DELETE FROM #__modules WHERE id IN (?, ?)', [$trick, $tricks]);
setRules("com_modules.module.$id", []);
clearCache();
sql('UPDATE #__modules SET checked_out = NULL, checked_out_time = NULL');

echo "Several layouts on one page\n";
save($admin, 0, ['title' => 'Around', 'alias' => 'around', 'content' => $layout('PAGE')]);
$page = newest();
sql('UPDATE #__modules SET published = 1 WHERE id IN (?, ?)', [$copies['Duplicate'], $copies['the batch']]);
clearCache();
$html = $visitor->get("index.php?option=com_bootcraft&view=page&id=$page");
check('the page and all modules are there', has($html, 'Title PAGE', 'Title ONE', 'Title COPY', 'Title THREE'));
check(
    'no id is there twice',
    repeatedIds($html) === [] && substr_count($html, 'id="bootcraft-') >= 4,
    json_encode(repeatedIds($html))
);
check('each has its own styles', has(
    $html,
    '.bootcraft-style-h1.bootcraft-style-h1{',
    ".bootcraft-style-m$id-h1.",
    ".bootcraft-style-m{$copies['Duplicate']}-h1."
));

echo "Every position of Cassiopeia\n";
$positions = [];

foreach (simplexml_load_file("$directory/templates/cassiopeia/templateDetails.xml")->positions->position as $position) {
    $positions[] = (string) $position;
}

// The error pages have two of their own.
$positions = preg_grep('/^error-/', $positions, PREG_GREP_INVERT) ?: [];
check('there are sixteen', count($positions) === 16, implode(', ', $positions));

foreach ($positions as $position) {
    sql('UPDATE #__modules SET position = ? WHERE id = ?', [$position, $id]);
    clearCache();
    $html = $visitor->get('index.php');
    check($position, $visitor->status === 200 && substr_count($html, 'Title ONE') === 1);
}

sql("UPDATE #__modules SET position = 'error-404' WHERE id = ?", [$id]);
clearCache();
$html = $visitor->get('index.php/there-is-no-such-page');
check('error-404', $visitor->status === 404 && has($html, 'Title ONE'), (string) $visitor->status);
sql("UPDATE #__modules SET position = 'sidebar-right' WHERE id = ?", [$id]);

echo "Inside an article, with Joomla's cache\n";
sql("UPDATE #__modules SET published = 0 WHERE id IN (?, ?)", [$copies['Duplicate'], $copies['the batch']]);
sql("UPDATE #__modules SET position = 'nowhere' WHERE id = ?", [$id]);
sql("INSERT INTO #__content (title, alias, introtext, `fulltext`, state, catid, created, modified, publish_up, access,"
    . " language, images, urls, attribs, metadata, metakey, metadesc)"
    . " VALUES ('With a module', 'with-a-module', ?, '', 1, 2, '2026-01-01', '2026-01-01',"
    . " '2026-01-01', 1, '*', '{}', '{}', '{}', '{}', '', '')", [
    "<p>Around</p>{loadmoduleid $id}",
]);
$article = (int) value('SELECT MAX(id) FROM #__content');
$view    = "index.php?option=com_content&view=article&id=$article";
clearCache();
check('{loadmoduleid} shows it', has($visitor->get($view), 'Around', 'Title ONE', "bootcraft-style-m$id-h1{"));
setCaching(2);

foreach (['the first time', 'from the cache'] as $when) {
    $html = $visitor->get($view);
    check("$when", has($html, 'Title ONE', "bootcraft-style-m$id-h1{", 'com_bootcraft/css/accordion'));
}

sql("UPDATE #__modules SET position = 'sidebar-right' WHERE id = ?", [$id]);
clearCache();
$visitor->get('index.php');
saveLayout($admin, $id, $layout('FRESH'));
closeModule($admin, $id);
check('a change is there at once, in spite of the cache', has($visitor->get('index.php'), 'Title FRESH'));
setCaching(0);

echo "If something is missing\n";
sql('UPDATE #__bootcraft_modules SET content = ? WHERE module_id = ?', ['{"broken', $id]);
$html = $visitor->get('index.php');
check('a damaged layout only takes the module away', $visitor->status === 200 && !has($html, MODULE_MARK));
$html = openModule($admin, $id);
check('the editor says so', has($html, 'is damaged and cannot be opened', 'Start with an empty page'));
$html    = $admin->get(
    "administrator/index.php?option=com_bootcraft&view=module&layout=builder&tmpl=component&id=$id&empty=1"
);
$options = editorOptions($html);
$answer  = saveLayout($admin, $id, $layout('ONE'), $options);
check('and it can be replaced', $answer['success'] && has($visitor->get('index.php'), 'Title ONE'));
closeModule($admin, $id);
enable('bootcraft', 'plugin', 0, 'system');
check('without the plugin, visitors still see it', has($visitor->get('index.php'), 'Title ONE'));
$html = $admin->get("administrator/index.php?option=com_modules&client_id=0&task=module.add&eid=$type");
check('and a new one has to be saved first', has($html, 'Save the module first') && !has($html, 'data-bootcraft-open'));
enable('bootcraft', 'plugin', 1, 'system');
enable('com_bootcraft', 'component', 0);
$html = $visitor->get('index.php');
check('without the component, the website works without it', $visitor->status === 200 && !has($html, MODULE_MARK));
$html = $admin->get("administrator/index.php?option=com_modules&client_id=0&task=module.edit&id=$id");
check('and the form says why', has($html, 'is switched off, so visitors do not see this module'));
enable('com_bootcraft', 'component', 1);
check('afterwards, it is back', has($visitor->get('index.php'), 'Title ONE'));

echo "Deleting\n";
sql('UPDATE #__modules SET checked_out = NULL, checked_out_time = NULL');

foreach ([$id, ...array_values($copies), $locked] as $module) {
    actOnModule($admin, 'modules.trash', $module);
    $admin->get(MODULES . '&filter[state]=-2');
    actOnModule($admin, 'modules.delete', $module);
}

$admin->get(MODULES . '&filter[state]=');
// Joomla has made one itself when the package was installed. It is not published and has no position.
check('the modules are gone', value("SELECT COUNT(*) FROM #__modules WHERE module = 'mod_bootcraft'") == 1
    && value("SELECT published FROM #__modules WHERE module = 'mod_bootcraft'") == 0);
check('with their layouts', value('SELECT COUNT(*) FROM #__bootcraft_modules') == 0);
check('and all versions', value("SELECT COUNT(*) FROM #__history WHERE item_id LIKE 'com_bootcraft.module.%'") == 0);
sql('DELETE FROM #__content WHERE id = ?', [$article]);
act($admin, 'trash', $page);
act($admin, 'delete', $page);
sql("UPDATE #__assets SET rules = ? WHERE name = 'com_modules'", [$rules]);

check('', true);
