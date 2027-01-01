<?php

/**
 * Tests that an update keeps what people have made with an earlier version: pages, articles, their versions, global
 * colours and saved sections.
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

const HISTORY = "SELECT COUNT(*) FROM #__history WHERE item_id LIKE 'com_bootcraft.%'";
const COLORS = ['colors' => [['id' => 'brand', 'title' => 'Brand', 'value' => '#0b6b61']], 'fonts' => []];

/**
 * What visitors get from a page: its texts, and every address in it. The markup around them may change.
 *
 * @return string[]
 */
function shown(Browser $visitor, int $id, string $kind = 'page'): array
{
    $option = $kind === 'page' ? 'com_bootcraft' : 'com_content';
    $html   = $visitor->get("index.php?option=$option&view=$kind&id=$id");
    check("$kind $id opens", $visitor->status === 200, (string) $visitor->status);

    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR);
    $xpath = new DOMXPath($document);
    $root  = '//div[contains(concat(" ", @class, " "), " com-bootcraft-page ")]';
    $shown = [];

    foreach ($xpath->query("$root//text()[normalize-space()] | $root//@href | $root//@src") as $node) {
        // The version in the address of a file changes with every update.
        $shown[] = preg_replace(['/\s+/', '/\?[0-9a-f]{6,}$/'], [' ', ''], trim((string) $node->nodeValue));
    }

    return $shown;
}

/**
 * Saves the layout of an article, made from what the editor gets.
 *
 * @param string|null $content By default, the layout that it has.
 *
 * @return array{success: bool, message: ?string, data: ?array<string, mixed>}
 */
function saveArticle(Browser $admin, int $id, ?string $content = null): array
{
    $html    = $admin->get("administrator/index.php?option=com_bootcraft&task=article.edit&id=$id");
    $options = editorOptions($html);
    $answer  = callTask($admin, 'article.saveContent', $options['token'] ?? 'none', [
        'id' => $id, 'content' => $content ?? editorPage($html), 'revision' => $options['revision'] ?? '',
    ]);
    $admin->post('administrator/index.php?option=com_bootcraft', [
        'task' => 'article.cancel', 'id' => $id, $options['token'] ?? 'none' => 1,
    ]);

    return $answer;
}

function layoutOf(int $id): ?string
{
    return value('SELECT content FROM #__bootcraft_articles WHERE article_id = ?', [$id]);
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
        $answer = saveArticle($admin, $id, (string) file_get_contents($sample));
        check("an article with $name is saved", $answer['success'], json_encode($answer));
        $articles[$id] = [
            'name' => $name, 'content' => layoutOf($id), 'shown' => shown($visitor, $id, 'article'),
        ];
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

    file_put_contents($file, json_encode([
        'pages' => $pages, 'articles' => $articles, 'history' => value(HISTORY),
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
    $answer = saveArticle($admin, $id);
    check("$name: it can be opened and saved", $answer['success'], json_encode($answer));
    check("$name: visitors still see the same", layoutOf($id) === $article['content']
        && shown($visitor, $id, 'article') === $article['shown']);
}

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
foreach (array_keys($state['pages']) as $id) {
    act($admin, 'trash', $id);
    act($admin, 'delete', $id);
}

foreach (array_keys($state['articles']) as $id) {
    sql('DELETE FROM #__content WHERE id = ?', [$id]);
    sql('DELETE FROM #__bootcraft_articles WHERE article_id = ?', [$id]);
    sql('DELETE FROM #__history WHERE item_id = ?', ["com_bootcraft.article.$id"]);
}

sql('DELETE FROM #__bootcraft_settings');
check('everything is deleted again', countPages() === 0
    && (int) value('SELECT COUNT(*) FROM #__bootcraft_sections') === 0 && (int) value(HISTORY) === 0);

check('', true);
