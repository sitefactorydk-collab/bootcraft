<?php

/**
 * Tests that an update keeps what people have made with an earlier version: pages, articles, modules, headers and
 * footers, their versions, global colours, saved sections, custom elements and connected AI apps.
 *
 * install-cycle.sh runs this twice, before and after the update. Afterwards, everything is deleted again:
 * php tests/joomla/upgrade.php <site directory> <site address> <administrator password> before <state file> <pages>
 * php tests/joomla/upgrade.php <site directory> <site address> <administrator password> after <state file>
 *
 * <pages> is the folder with the sample pages of the earlier version, because it may not know newer ones.
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';
require __DIR__ . '/app.php';

const HISTORY = "SELECT COUNT(*) FROM #__history WHERE item_id LIKE 'com_bootcraft.%'";
const COLORS = ['colors' => [['id' => 'brand', 'title' => 'Brand', 'value' => '#0b6b61']], 'fonts' => []];

/**
 * What visitors get from a page: its texts, and every address in it. The markup around them may change.
 *
 * @return string[]
 */
function shown(Browser $visitor, int $id, string $kind = 'page'): array
{
    // Modules are all on the home page, and only while they are compared. Otherwise, they would be on every page.
    sql("UPDATE #__modules SET published = ? WHERE module = 'mod_bootcraft' AND title LIKE 'Before %'", [
        (int) ($kind === 'module'),
    ]);

    // The same for headers and footers.
    if (hasParts()) {
        sql("UPDATE #__bootcraft_parts SET published = ? WHERE title LIKE 'Before %'", [(int) ($kind === 'part')]);
    }

    $html = $visitor->get(match ($kind) {
        'page'    => "index.php?option=com_bootcraft&view=page&id=$id",
        'article' => "index.php?option=com_content&view=article&id=$id",
        'module', 'part' => '',
    });
    check("$kind $id opens", $visitor->status === 200, (string) $visitor->status);

    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR);
    $xpath = new DOMXPath($document);
    $class = ['module' => 'mod-bootcraft', 'part' => 'bootcraft-part'][$kind] ?? 'com-bootcraft-page';
    $root  = "//div[contains(concat(' ', @class, ' '), ' $class ')]";
    $shown = [];

    foreach ($xpath->query("$root//text()[normalize-space()] | $root//@href | $root//@src") as $node) {
        // The version in the address of a file changes with every update.
        $shown[] = preg_replace(['/\s+/', '/\?[0-9a-f]{6,}$/'], [' ', ''], trim((string) $node->nodeValue));
    }

    return $shown;
}

/**
 * Headers and footers came with 1.1.0.
 */
function hasParts(): bool
{
    static $has = null;

    return $has ??= sql("SHOW TABLES LIKE '%bootcraft_parts'") !== [];
}

/**
 * Everything that the earlier version has stored of a header or footer, apart from when it was changed.
 *
 * @param string[] $names
 *
 * @return array<string, mixed>
 */
function storedPart(int $id, array $names): array
{
    return sql('SELECT ' . implode(', ', $names) . ' FROM #__bootcraft_parts WHERE id = ?', [$id])[0] ?? [];
}

const PART_COLUMNS = ['title', 'kind', 'position', 'content', 'language', 'assignment', 'menu_items', 'created'];

/**
 * Saves the layout of an article, a module, a header or a footer, made from what the editor gets.
 *
 * @param string|null $content By default, the layout that it has.
 *
 * @return array{success: bool, message: ?string, data: ?array<string, mixed>}
 */
function saveAttached(Browser $admin, string $kind, int $id, ?string $content = null): array
{
    $html    = $admin->get("administrator/index.php?option=com_bootcraft&task=$kind.edit&id=$id"
        . ($kind === 'part' ? '&layout=builder&tmpl=component' : ''));
    $options = editorOptions($html);
    $answer  = callTask($admin, "$kind.saveContent", $options['token'] ?? 'none', [
        'id' => $id, 'content' => $content ?? editorPage($html), 'revision' => $options['revision'] ?? '',
    ]);
    $admin->post('administrator/index.php?option=com_bootcraft', [
        'task' => "$kind.cancel", 'id' => $id, $options['token'] ?? 'none' => 1,
    ]);

    return $answer;
}

function layoutOf(int $id, string $kind = 'article'): ?string
{
    return value("SELECT content FROM #__bootcraft_{$kind}s WHERE {$kind}_id = ?", [$id]);
}

/**
 * What visitors get from the page with the custom element, and its CSS.
 *
 * @return string[]
 */
function shownElement(Browser $visitor, int $id): array
{
    $html = $visitor->get("index.php?option=com_bootcraft&view=page&id=$id");
    check('the page with the custom element opens', $visitor->status === 200, (string) $visitor->status);
    preg_match('~<div class="custom-price-list".*?</ul>~s', $html, $list);
    preg_match('~\.custom-price-list[^<]*~', $html, $css);

    return [$list[0] ?? '', $css[0] ?? ''];
}

[$directory, $address, $password] = site($argv);
[, , , , $when, $file]            = $argv;

$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);

if ($when === 'before') {
    echo "Content from the earlier version\n";
    $pages    = [];
    $articles = [];
    $modules  = [];
    // The first beta had no articles.
    $has      = sql("SHOW TABLES LIKE '%bootcraft_articles'") !== [];

    foreach (glob("$argv[6]/*.json") ?: [] as $sample) {
        $name = basename($sample, '.json');
        save($admin, 0, ['title' => "Before $name", 'content' => (string) file_get_contents($sample)]);
        $id = newest();
        $pages[$id] = ['name' => $name, 'content' => column($id, 'content'), 'shown' => shown($visitor, $id)];

        if (!$has) {
            continue;
        }

        sql("INSERT INTO #__content (title, alias, introtext, `fulltext`, state, catid, created, modified, publish_up,"
            . " access, language, images, urls, attribs, metadata, metakey, metadesc) VALUES (?, ?, '', '', 1, 2,"
            . " '2026-01-01', '2026-01-01', '2026-01-01', 1, '*', '{}', '{}', '{}', '{}', '', '')", [
            "Before $name", "before-$name",
        ]);
        $id     = (int) value('SELECT MAX(id) FROM #__content');
        $answer = saveAttached($admin, 'article', $id, (string) file_get_contents($sample));
        check("an article with $name is saved", $answer['success'], json_encode($answer));
        $articles[$id] = [
            'name' => $name, 'content' => layoutOf($id), 'shown' => shown($visitor, $id, 'article'),
        ];

        // Modules came with the third beta.
        if (sql("SHOW TABLES LIKE '%bootcraft_modules'") === []) {
            continue;
        }

        sql("INSERT INTO #__modules"
            . " (title, module, position, published, access, showtitle, params, client_id, language)"
            . " VALUES (?, 'mod_bootcraft', 'sidebar-right', 0, 1, 0, '{}', 0, '*')", ["Before $name"]);
        $id = (int) value('SELECT MAX(id) FROM #__modules');
        sql('INSERT INTO #__modules_menu (moduleid, menuid) VALUES (?, 0)', [$id]);
        $answer = saveAttached($admin, 'module', $id, (string) file_get_contents($sample));
        check("a module with $name is saved", $answer['success'], json_encode($answer));
        $modules[$id] = ['name' => $name, 'content' => layoutOf($id, 'module')];
    }

    check('there are sample pages', count($pages) > 5);
    check('with texts and addresses to compare', count(array_merge(...array_column($pages, 'shown'))) > 100);

    $token  = $admin->token(LIST_VIEW);
    $answer = callTask($admin, 'library.add', $token, [
        'title' => 'Before', 'content' => page(element('h1', 'heading', ['text' => 'Saved before'])),
    ]);
    check('a section is saved', $answer['success'], json_encode($answer));
    $answer = callTask($admin, 'design.save', $token, ['design' => json_encode(COLORS), 'revision' => '']);
    check('a global colour is saved', $answer['success'], json_encode($answer));

    setAccess(1);
    $app = new App("$address/" . API);
    connect($app, $admin, 'pages:publish', true);
    $guide = (string) file_get_contents("$argv[6]/../../../packages/mcp/resources/element-guide.md");
    preg_match('/```json\n(.*?)```/s', $guide, $match);
    $app->use('create_custom_element', json_decode($match[1] ?? '', true) ?: []);
    $html = $admin->get('administrator/index.php?option=com_bootcraft&view=element&name=price-list');
    preg_match('/name="revision" value="([0-9a-f]{32})"/', $html, $revision);
    preg_match('/name="([0-9a-f]{32})" value="1"/', $html, $token);
    $admin->post('administrator/index.php?option=com_bootcraft&view=elements', [
        'task' => 'element.approve', 'name' => 'price-list', 'revision' => $revision[1] ?? '', $token[1] ?? '' => 1,
    ]);
    $made = $app->use('create_page', ['title' => 'Before custom', 'elements' => [
        ['type' => 'section', 'children' => [['type' => 'custom/price-list', 'props' => [
            'heading' => 'Prices before', 'items' => [['name' => 'Haircut', 'price' => '45']],
        ]]]],
    ]]);
    check('a custom element is made and used', isset($made['id']), json_encode($made));
    $app->use('set_page_status', ['id' => $made['id'] ?? 0, 'status' => 'published']);
    $custom = ['id' => $made['id'] ?? 0, 'shown' => shownElement($visitor, $made['id'] ?? 0)];
    check('visitors see it with its CSS', has($custom['shown'][0], 'Prices before', 'Haircut')
        && $custom['shown'][1] !== '', json_encode($custom));

    $parts = [];

    foreach (hasParts() ? ['header' => 'topbar', 'footer' => 'footer'] : [] as $kind => $position) {
        $admin->post('administrator/index.php?option=com_bootcraft&layout=edit&id=0', [
            'jform' => [
                'id' => 0, 'title' => "Before $kind", 'kind' => $kind, 'position' => $position, 'published' => 1,
                'language' => '*', 'assignment' => 'all',
            ],
            'task'  => 'part.save',
            $admin->token("administrator/index.php?option=com_bootcraft&task=part.add&kind=$kind") => 1,
        ]);
        $id = (int) value('SELECT MAX(id) FROM #__bootcraft_parts WHERE kind = ?', [$kind]);
        check("a $kind is made", $id > 0);

        // The header keeps what every new one begins with: the logo and the main menu. The footer gets other elements.
        $sample = $kind === 'header' ? null : (string) file_get_contents("$argv[6]/blocks.json");
        $answer = saveAttached($admin, 'part', $id, $sample);
        check("the content of the $kind is saved", $answer['success'], json_encode($answer));
        $parts[$id] = ['name' => $kind, 'stored' => storedPart($id, PART_COLUMNS)];
    }

    $shownParts = $parts === [] ? [] : shown($visitor, 0, 'part');
    check('visitors see the header and the footer', $parts === [] || (in_array('Home', $shownParts, true)
        && count($shownParts) > 10), json_encode($shownParts));

    file_put_contents($file, json_encode([
        'parts' => $parts, 'shownParts' => $shownParts,
        'custom' => $custom, 'app' => ['client' => $app->clientId, 'key' => $app->refreshKey],
        'pages' => $pages, 'articles' => $articles, 'modules' => $modules,
        'shownModules' => $modules === [] ? [] : shown($visitor, 0, 'module'), 'history' => value(HISTORY),
    ], JSON_THROW_ON_ERROR));
    check('', true);
}

echo "Content after the update\n";
$state = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
check('all versions are kept', value(HISTORY) === $state['history'] && $state['history'] > 0);

foreach ($state['pages'] as $id => $page) {
    $name = $page['name'];
    check("$name: the stored page is the same", column($id, 'content') === $page['content']);
    check("$name: visitors see the same", shown($visitor, $id) === $page['shown']);
    $stored = editorPage(openEditor($admin, $id));
    check("$name: the editor opens it", $stored !== '');
    $answer = saveContent($admin, $id, $stored);
    check("$name: it can be saved", $answer['success'], json_encode($answer));
    closePage($admin, $id);
    check("$name: visitors still see the same", shown($visitor, $id) === $page['shown']);
}

foreach ($state['articles'] as $id => $article) {
    $name = "article with {$article['name']}";
    check("$name: the stored layout is the same", layoutOf($id) === $article['content']);
    check("$name: visitors see the same", shown($visitor, $id, 'article') === $article['shown']);
    $answer = saveAttached($admin, 'article', $id);
    check("$name: it can be opened and saved", $answer['success'], json_encode($answer));
    check("$name: visitors still see the same", layoutOf($id) === $article['content']
        && shown($visitor, $id, 'article') === $article['shown']);
}

if ($state['modules'] !== []) {
    check('there are modules to compare', count($state['shownModules']) > 50);
    check('visitors see the same in all modules', shown($visitor, 0, 'module') === $state['shownModules']);

    foreach ($state['modules'] as $id => $module) {
        $name = "module with {$module['name']}";
        check("$name: the stored layout is the same", layoutOf($id, 'module') === $module['content']);
        $answer = saveAttached($admin, 'module', $id);
        check("$name: it can be opened and saved", $answer['success']
            && layoutOf($id, 'module') === $module['content'], json_encode($answer));
    }

    check('visitors still see the same in all modules', shown($visitor, 0, 'module') === $state['shownModules']);
}

if ($state['parts'] !== []) {
    check('visitors see the same header and footer', shown($visitor, 0, 'part') === $state['shownParts']);

    foreach ($state['parts'] as $id => $part) {
        check("{$part['name']}: everything stored is the same", storedPart($id, PART_COLUMNS) === $part['stored']);
        $answer = saveAttached($admin, 'part', $id);
        check("{$part['name']}: it can be opened and saved", $answer['success']
            && storedPart($id, PART_COLUMNS) === $part['stored'], json_encode($answer));
    }

    check('visitors still see the same header and footer', shown($visitor, 0, 'part') === $state['shownParts']);
}

$custom = $state['custom'];
check('visitors see the same custom element', shownElement($visitor, $custom['id']) === $custom['shown']);
$app = new App("$address/" . API);
$app->start();
$app->clientId = $state['app']['client'];
$app->exchange(['grant_type' => 'refresh_token', 'refresh_token' => $state['app']['key']]);
$page = $app->use('get_page', ['id' => $custom['id']]);
check('the AI app is still connected', ($page['title'] ?? '') === 'Before custom', json_encode($page));
$stored = editorPage(openEditor($admin, $custom['id']));
$answer = saveContent($admin, $custom['id'], $stored);
check('the editor opens and saves the page with the custom element', $answer['success']
    && has($stored, 'Prices before'), json_encode($answer));
closePage($admin, $custom['id']);
check('visitors still see the same custom element', shownElement($visitor, $custom['id']) === $custom['shown']);

$token  = $admin->token(LIST_VIEW);
$answer = callTask($admin, 'library.all', $token);
$first  = $answer['data']['sections'][0] ?? [];
check('the saved section is there', ($first['title'] ?? '') === 'Before', json_encode($answer));
$answer = callTask($admin, 'library.section', $token, ['section' => $first['id'] ?? 0]);
check('and can be used', has($answer['data']['html'] ?? '', 'Saved before'), json_encode($answer));
callTask($admin, 'library.remove', $token, ['section' => $first['id'] ?? 0]);
$names  = array_map(static fn (array $page): string => $page['name'], $state['pages']);
$styled = (int) array_search('styles', $names, true);
check('visitors get the global colour', has(
    $visitor->get("index.php?option=com_bootcraft&view=page&id=$styled"),
    '--bootcraft-color-brand:#0b6b61;'
));

// The other tests expect a site without any content.
foreach ([...array_keys($state['pages']), $custom['id']] as $id) {
    act($admin, 'trash', $id);
    act($admin, 'delete', $id);
}

foreach (array_keys($state['articles']) as $id) {
    sql('DELETE FROM #__content WHERE id = ?', [$id]);
    sql('DELETE FROM #__bootcraft_articles WHERE article_id = ?', [$id]);
    sql('DELETE FROM #__history WHERE item_id = ?', ["com_bootcraft.article.$id"]);
}

foreach (array_keys($state['modules']) as $id) {
    sql('DELETE FROM #__modules WHERE id = ?', [$id]);
    sql('DELETE FROM #__modules_menu WHERE moduleid = ?', [$id]);
    sql('DELETE FROM #__bootcraft_modules WHERE module_id = ?', [$id]);
    sql('DELETE FROM #__history WHERE item_id = ?', ["com_bootcraft.module.$id"]);
}

foreach (array_keys($state['parts']) as $id) {
    sql('DELETE FROM #__bootcraft_parts WHERE id = ?', [$id]);
    sql('DELETE FROM #__history WHERE item_id = ?', ["com_bootcraft.part.$id"]);
}

sql('DELETE FROM #__bootcraft_settings');
sql('DELETE FROM #__bootcraft_elements');
sql('DELETE FROM #__bootcraft_keys');
sql('DELETE FROM #__bootcraft_connections');
setAccess(0);
check('everything is deleted again', countPages() === 0
    && (int) value('SELECT COUNT(*) FROM #__bootcraft_sections') === 0 && (int) value(HISTORY) === 0);

check('', true);
