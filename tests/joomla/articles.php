<?php

/**
 * Tests the editor in Joomla's articles: the layout for visitors, and that lists, search, feeds, workflows, versions,
 * tags and everything else of Joomla go on working. Also what is left if Bootcraft is switched off.
 *
 * install-cycle.sh runs this after pages.php, which has made the user "manager". By hand, on a test site only:
 * php tests/joomla/articles.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

const ARTICLES = 'administrator/index.php?option=com_content&view=articles';
const MARK = 'com-bootcraft-article';
const FORM = 'administrator/index.php?option=com_content&layout=edit&id=';

/**
 * Sends Joomla's form for an article. The category is "Uncategorised".
 *
 * @param array<string, mixed> $fields What is different from a published article for everybody.
 * @param array<string, mixed> $more   Next to the fields of the form.
 */
function saveArticle(Browser $browser, int $id, array $fields, string $task = 'article.save', array $more = []): string
{
    $token = $browser->token('administrator/index.php?option=com_content&task=article.'
        . ($id ? "edit&id=$id" : 'add'));
    // Joomla's search only finds what was published before this minute.
    $base  = $id === 0 ? ['state' => 1, 'alias' => '', 'articletext' => '', 'publish_up' => '2026-01-01 00:00:00']
        : (array) sql(
            'SELECT title, alias, state, publish_up FROM #__content WHERE id = ?',
            [$id]
        )[0];

    return $browser->post(FORM . $id, [
        'jform' => $fields + $base + ['catid' => 2, 'access' => 1, 'language' => '*', 'id' => $id],
        'task'  => $task,
        $token  => 1,
    ] + $more);
}

function article(int $id, string $column): mixed
{
    return value("SELECT `$column` FROM #__content WHERE id = ?", [$id]);
}

function newestArticle(): int
{
    return (int) value('SELECT MAX(id) FROM #__content');
}

/**
 * Opens an article in the editor, as the button in the form does after saving.
 */
function openArticle(Browser $browser, int $id, string $from = ''): string
{
    $html = $browser->get("administrator/index.php?option=com_bootcraft&task=article.edit&id=$id");

    return $from === '' ? $html : $browser->get(
        "administrator/index.php?option=com_bootcraft&view=article&layout=builder&tmpl=component&id=$id&from=$from"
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
    $options ??= editorOptions(openArticle($browser, $id));

    return callTask($browser, 'article.saveContent', $options['token'] ?? 'none', [
        'id' => $id, 'content' => $content, 'revision' => $options['revision'] ?? '',
    ]);
}

function closeArticle(Browser $browser, int $id): void
{
    $browser->post('administrator/index.php?option=com_bootcraft', [
        'task' => 'article.cancel', 'id' => $id, $browser->token(ARTICLES) => 1,
    ]);
}

function layoutOf(int $id): ?string
{
    return value('SELECT content FROM #__bootcraft_articles WHERE article_id = ?', [$id]);
}

/**
 * @param array<string, mixed> $options
 */
function setContentOptions(array $options): void
{
    foreach ($options as $name => $value) {
        sql(
            "UPDATE #__extensions SET params = JSON_SET(params, '$.$name', ?) WHERE element = 'com_content'",
            [(string) $value]
        );
    }

    clearCache();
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
 * The part of a page that belongs to the component.
 */
function main(string $html): string
{
    return preg_match('~<main>(.*)</main>~s', $html, $match) ? $match[1] : '';
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$other   = new Browser($address);
$manager = new Browser($address);
$visitor = new Browser($address);
$group   = (int) value(
    "SELECT group_id FROM #__user_usergroup_map JOIN #__users ON id = user_id WHERE username = 'manager'"
);
setRules('com_bootcraft', ['core.manage' => [$group => 1]]);
$admin->logIn('admin', $password);
$other->logIn('admin', $password);
$manager->logIn('manager', $password);

$blog   = 'index.php?option=com_content&view=category&layout=blog&id=2';
$feed   = 'index.php?option=com_content&view=category&id=2&format=feed&type=rss';
$search = 'index.php?option=com_finder&view=search&q=';
$view   = static fn (int $id): string => "index.php?option=com_content&view=article&id=$id";
$layout = static fn (string $word): string => page(
    element('h1', 'heading', ['text' => "Title $word", 'level' => 2]),
    element('t1', 'text', ['content' => "<p>The first paragraph has the word intro$word.</p>"]),
    element('a1', 'accordion', [], [
        element('a2', 'accordion-item', ['title' => "Closed $word", 'open' => false], [
            element('t2', 'text', ['content' => "<p>Inside the accordion is hidden$word, with <a href=\"index.php\">"
                . 'a link</a>.</p>']),
        ]),
    ]),
);

enable('finder', 'plugin', 1, 'content');
enable('schemaorg', 'plugin', 1, 'system');

echo "Articles: one without a layout\n";
saveArticle($admin, 0, [
    'title' => 'Article', 'articletext' => '<p>Old <b>text</b> of it.</p><p><img src="images/a.jpg" alt="A"></p>'
        . '<hr id="system-readmore"><p>The rest.</p>',
]);
$id   = newestArticle();
$html = $visitor->get($view($id));
check('it is shown as always', has($html, 'Old <b>text</b> of it.') && !has($html, MARK));
$html = $admin->get("administrator/index.php?option=com_content&task=article.edit&id=$id");
check('the form still has the text editor', has($html, 'name="jform[articletext]"'));
check('and a button for the editor', has($html, 'data-bootcraft-open="article"', 'Edit with Bootcraft'));
$html = $admin->get('administrator/index.php?option=com_content&task=article.add');
check('the form for a new one has the button, too', has($html, 'data-bootcraft-open="article"'));

echo "Opening it in the editor\n";
$next = base64_encode("index.php?option=com_bootcraft&task=article.edit&id=$id");
$html = saveArticle($admin, $id, [
    'title' => 'Article 2', 'articletext' => article($id, 'introtext') . '<hr id="system-readmore">'
        . article($id, 'fulltext'),
], 'article.save', ['bootcraft_action' => 'open', 'return' => $next]);
$options = editorOptions($html);
check('the button saves the form and opens the editor', article($id, 'title') === 'Article 2'
    && ($options['kind'] ?? '') === 'article' && ($options['id'] ?? 0) === $id);
$page = json_decode(editorPage($html), true);
check('it starts with the text', array_column($page['root'][0]['children'] ?? [], 'type') === ['text', 'image', 'text']
    && $options['isUnsaved'] === true, editorPage($html));
check('visitors still see the text', has($visitor->get($view($id)), 'Old <b>text</b> of it.')
    && layoutOf($id) === null);
$html = saveArticle(
    $admin,
    0,
    ['title' => 'Brand new'],
    'article.save',
    ['bootcraft_action' => 'open', 'return' => base64_encode('index.php?option=com_bootcraft&task=article.edit')]
);
$new = newestArticle();
check('a new article opens after it is saved', $new > $id && (editorOptions($html)['id'] ?? 0) === $new);
check('with an empty page', editorPage($html) === '{"schemaVersion":2,"root":[]}', editorPage($html));
closeArticle($admin, $new);
check('closing releases it', article($new, 'checked_out') === null);

echo "What Joomla stores with an article\n";
sql("INSERT INTO #__tags (parent_id, lft, rgt, level, path, title, alias, description, published, access, params,"
    . " metadesc, metakey, metadata, created_time, modified_time, images, urls, language)"
    . " VALUES (1, 1, 2, 1, 'news', 'News', 'news', '', 1, 1, '{}', '', '', '{}', NOW(), NOW(), '{}', '{}', '*')");
$tag = (int) value('SELECT MAX(id) FROM #__tags');
sql('UPDATE #__tags SET rgt = 3 WHERE id = 1');
sql("INSERT INTO #__fields (context, title, name, label, type, state, access, language, params, fieldparams,"
    . " description, note, default_value, created_time, modified_time)"
    . " VALUES ('com_content.article', 'Colour', 'colour', 'Colour', 'text', 1, 1, '*', '{}', '{}', '', '', '',"
    . ' NOW(), NOW())');
saveArticle($admin, $id, [
    'title' => 'Article 2', 'alias' => 'article', 'tags' => [$tag], 'featured' => 1, 'metadesc' => 'About it',
    'com_fields' => ['colour' => 'green'], 'articletext' => '<p>Old text.</p>',
    'images' => ['image_intro' => 'images/intro.jpg', 'image_intro_alt' => 'Intro'],
    'attribs' => ['show_author' => '0'],
]);
sql("INSERT INTO #__schemaorg (itemId, context, schemaType, `schema`) VALUES (?, 'com_content.article', 'Person',"
    . " '{\"@type\":\"Person\",\"name\":\"Anna\"}')", [$id]);
$with = static fn (): array => [
    'tags'     => value('SELECT GROUP_CONCAT(tag_id) FROM #__contentitem_tag_map WHERE content_item_id = ?', [$id]),
    'field'    => value('SELECT GROUP_CONCAT(value) FROM #__fields_values WHERE item_id = ?', [$id]),
    'schema'   => value('SELECT `schema` FROM #__schemaorg WHERE itemId = ?', [$id]),
    'stage'    => value('SELECT stage_id FROM #__workflow_associations WHERE item_id = ?', [$id]),
    'featured' => value('SELECT COUNT(*) FROM #__content_frontpage WHERE content_id = ?', [$id]),
] + sql('SELECT title, alias, state, catid, created, created_by, publish_up, publish_down, images, urls, attribs,'
    . ' featured, metadesc, metadata, access, language, ordering FROM #__content WHERE id = ?', [$id])[0];
$before = $with();
check('there is something to lose', $before['tags'] == $tag && $before['field'] === 'green'
    && $before['schema'] !== null && $before['stage'] > 0 && $before['featured'] == 1, json_encode($before));

echo "Saving a layout\n";
$answer = saveLayout($admin, $id, $layout('ONE'));
check('it is saved', $answer['success'], json_encode($answer));
$after = $with();
$same  = static fn (array $values): array => [json_decode((string) $values['schema'], true)] + $values;
check('everything else about the article is the same', array_diff_key($same($before), ['schema' => 1])
    === array_diff_key($same($after), ['schema' => 1]), json_encode([$before, $after]));
check('the intro ends with the first paragraph', article($id, 'introtext')
    === "<h2>Title ONE</h2>\n<p>The first paragraph has the word introONE.</p>", article($id, 'introtext'));
check('the rest has what is hidden at first', article($id, 'fulltext') === "<h3>Closed ONE</h3>\n<p>Inside the"
    . ' accordion is hiddenONE, with <a href="index.php">a link</a>.</p>', article($id, 'fulltext'));
$html = main($visitor->get($view($id)));
check('visitors see the layout', has($html, MARK, 'accordion-button', 'hiddenONE'));
check('once', substr_count($html, 'introONE') === 1 && !has($html, 'Old text'));
$html = $visitor->get($view($id));
check('with the CSS and JavaScript of its elements', has($html, 'accordion.css', 'collapse'));
check('the title of the article is there', has(main($html), 'Article 2'));
$options = editorOptions(openArticle($admin, $id));
check('the editor opens the layout', has(editorPage(openArticle($admin, $id)), 'introONE')
    && $options['isUnsaved'] === false);
check('saving the same again is fine', saveLayout($admin, $id, editorPage(openArticle($admin, $id)))['success']);

echo "Lists, feeds and search\n";
$html = main($visitor->get($blog));
check('a blog shows the intro', has($html, '<p>The first paragraph has the word introONE.</p>'));
check('with "Read more", without the rest and without a layout', has($html, 'Read more: Article 2')
    && !has($html, 'hiddenONE') && !has($html, MARK));
check('the list of featured articles, too', has(main($visitor->get('index.php')), 'introONE'));
$xml = $visitor->get($feed);
check('a feed has the intro', simplexml_load_string($xml) !== false && has($xml, 'introONE')
    && !has($xml, MARK) && !has($xml, 'schemaVersion'));
setContentOptions(['feed_summary' => 1]);
check('or the whole text', has($visitor->get($feed), 'introONE', 'hiddenONE'));
setContentOptions(['feed_summary' => 0]);
check('search finds the intro', has(main($visitor->get($search . 'introONE')), 'Article 2'));
check('search finds a text that is hidden at first', has(main($visitor->get($search . 'hiddenONE')), 'Article 2'));
check('a list of a tag shows it', has(
    main($visitor->get("index.php?option=com_tags&view=tag&id=$tag")),
    'Article 2'
));
sql("INSERT INTO #__modules (title, note, content, ordering, position, published, module, access, showtitle, params,"
    . " client_id, language) VALUES ('Articles', '', '', 1, 'sidebar-right', 1, 'mod_articles', 1, 1, ?, 0, '*')", [
    json_encode([
        'mode' => 'normal', 'count' => 5, 'show_introtext' => 1, 'introtext_limit' => 0, 'item_title' => 1,
        // So the module asks the plugins about this article, too, in the same way as the page does.
        'show_readmore' => 1, 'trigger_events' => 1, 'exclude_current' => 0, 'category_filtering_type' => 1,
    ]),
]);
$module = (int) value('SELECT MAX(id) FROM #__modules');
sql('INSERT INTO #__modules_menu VALUES (?, 0)', [$module]);
$html = $visitor->get($view($id));
$side = (string) strstr($html, 'container-sidebar-right');
check('a module with articles shows the intro', has($side, 'introONE') && !has($side, 'hiddenONE')
    && !has($side, MARK));
check('and the page of the article still has one layout', substr_count($html, MARK) === 1);
sql('DELETE FROM #__modules WHERE id = ?', [$module]);
sql('DELETE FROM #__modules_menu WHERE moduleid = ?', [$module]);
closeArticle($admin, $id);

echo "Content plugins\n";
saveArticle($admin, 0, ['title' => 'With a module']);
$plugin = newestArticle();
saveLayout($admin, $plugin, page(element('t1', 'text', ['content' => '<p>Here {loadmodule mod_login} is</p>'])));
closeArticle($admin, $plugin);
$html = main($visitor->get($view($plugin)));
check('{loadmodule} works inside a layout', has($html, MARK, 'mod-login') && !has($html, '{loadmodule'));

echo "The form of an article with a layout\n";
$html = $admin->get("administrator/index.php?option=com_content&task=article.edit&id=$id");
check('there is no text editor', !has($html, 'name="jform[articletext]"') && has($html, 'This article is made with'));
$text = article($id, 'introtext');
$html = saveArticle($admin, $id, ['title' => 'Article 3']);
check('the title can be changed', article($id, 'title') === 'Article 3' && article($id, 'introtext') === $text
    && has($visitor->get($view($id)), MARK, 'Article 3'));
$html = saveArticle($admin, $id, ['articletext' => '<p>From an old window</p>']);
check('a text from an old window is not saved, and the user is told', article($id, 'introtext') === $text
    && has(messages($html), 'The text from this form was not saved'), messages($html));

echo "Somebody changes the text without the editor\n";
$layoutOne = layoutOf($id);
$userId    = (int) value("SELECT id FROM #__users WHERE username = 'admin'");
$seed      = base64_encode(random_bytes(32));
sql("DELETE FROM #__user_profiles WHERE user_id = ? AND profile_key LIKE 'joomlatoken.%'", [$userId]);
sql("INSERT INTO #__user_profiles VALUES (?, 'joomlatoken.token', ?, 1), (?, 'joomlatoken.enabled', '1', 2)", [
    $userId, $seed, $userId,
]);
$key     = hash_hmac('sha256', base64_decode($seed), (new JConfig())->secret);
$request = curl_init("$address/api/index.php/v1/content/articles/$id");
curl_setopt_array($request, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => 'PATCH',
    CURLOPT_POSTFIELDS => json_encode([
        'introtext' => '<p>New text from a web service.</p>', 'fulltext' => '', 'title' => 'Article 4',
    ]),
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json', 'Accept: application/vnd.api+json',
        'X-Joomla-Token: ' . base64_encode("sha256:$userId:$key"),
    ],
]);
$json = (string) curl_exec($request);
check('a web service can', curl_getinfo($request, CURLINFO_RESPONSE_CODE) === 200
    && article($id, 'introtext') === '<p>New text from a web service.</p>', $json);
$html = main($visitor->get($view($id)));
check('visitors see the new text', has($html, 'New text from a web service.') && !has($html, MARK));
check('the layout is kept', layoutOf($id) === $layoutOne);
check('the form has the text editor again', has(
    $admin->get("administrator/index.php?option=com_content&task=article.edit&id=$id"),
    'name="jform[articletext]"'
));
$html = openArticle($admin, $id);
check('the editor asks what to start with', editorPage($html) === ''
    && has($html, 'was changed without Bootcraft', 'from=text', 'from=layout'));
check('with the text', has(editorPage(openArticle($admin, $id, 'text')), 'from a web service'));
$html = openArticle($admin, $id, 'layout');
check('or the layout', has(editorPage($html), 'introONE'));
$answer = saveLayout($admin, $id, editorPage($html), editorOptions($html));
check('saving it brings the layout back', $answer['success'] && has($visitor->get($view($id)), MARK, 'introONE')
    && has((string) article($id, 'introtext'), 'introONE'), json_encode($answer));
// What a text editor does if somebody only opens and saves.
sql(
    'UPDATE #__content SET introtext = ?, `fulltext` = ? WHERE id = ?',
    [
        str_replace(["\n", '<h2>'], ["\r\n\r\n", ' <h2>'], (string) article($id, 'introtext')),
        str_replace('. ', ".\n", (string) article($id, 'fulltext')), $id,
    ]
);
check('other spaces and line breaks change nothing', has($visitor->get($view($id)), MARK));

echo "The normal text editor\n";
closeArticle($admin, $id);
$html = saveArticle($admin, $id, [], 'article.apply', ['bootcraft_action' => 'switch-off']);
check('the button in the form goes back to it', has($html, 'name="jform[articletext]"'));
$html = main($visitor->get($view($id)));
check('visitors see the text, with what was hidden', has($html, 'introONE', 'hiddenONE') && !has($html, MARK));
$html = openArticle($admin, $id);
check('the editor opens the layout again without a question', has(editorPage($html), 'accordion'));
saveLayout($admin, $id, editorPage($html), editorOptions($html));
check('and saving shows it again', has($visitor->get($view($id)), MARK));

echo "Versions\n";
$answer = saveLayout($admin, $id, $layout('TWO'));
check('a second layout is saved', $answer['success'] && has($visitor->get($view($id)), 'introTWO'));
$token  = editorOptions(openArticle($admin, $id))['token'];
$answer = callTask($admin, 'article.versions', $token, ['id' => $id]);
$list   = $answer['data']['versions'] ?? [];
check('the editor lists the versions', count($list) === 2 && $list[0]['isCurrent'], json_encode($answer));
$answer = callTask($admin, 'article.version', $token, ['id' => $id, 'version' => $list[1]['id'] ?? 0]);
check('and shows an earlier one', has((string) json_encode($answer), 'introONE'));
closeArticle($admin, $id);
$version = (int) value("SELECT MAX(version_id) FROM #__history WHERE item_id = ? AND version_data LIKE '%introONE%'", [
    "com_content.article.$id",
]);
check('Joomla has its own version with the text', $version > 0);
// Joomla's window for versions does the same.
$token = $admin->token("administrator/index.php?option=com_content&task=article.edit&id=$id");
$html  = $admin->get(
    "administrator/index.php?option=com_content&task=article.loadhistory&version_id=$version&$token=1"
);
check('if Joomla brings it back', has((string) article($id, 'introtext'), 'introONE')
    && has((string) layoutOf($id), 'introTWO'), messages($html));
$html = main($visitor->get($view($id)));
check('visitors get the layout of that time', has($html, MARK, 'introONE', 'accordion-button')
    && !has($html, 'introTWO'));
check('and the editor opens it', has(editorPage(openArticle($admin, $id)), 'introONE'));
check('it can be saved', saveLayout($admin, $id, $layout('THREE'))['success']);
closeArticle($admin, $id);

echo "Copies\n";
saveArticle($admin, $id, ['title' => 'Copy', 'alias' => ''], 'article.save2copy');
$copy = newestArticle();
check('"Save as Copy" copies the text and the layout', $copy > $id && article($copy, 'introtext')
    === article($id, 'introtext') && layoutOf($copy) === layoutOf($id));
$admin->get("administrator/index.php?option=com_content&task=article.edit&id=$copy");
saveLayout($admin, $copy, $layout('COPY'));
closeArticle($admin, $copy);
check('a change of the copy does not change the original', has((string) layoutOf($copy), 'introCOPY')
    && has((string) layoutOf($id), 'introTHREE') && has($visitor->get($view($id)), 'introTHREE'));
$token = $admin->token(ARTICLES);
$admin->post(ARTICLES, [
    'task' => 'article.batch', 'cid' => [$id, $new], 'boxchecked' => 2, $token => 1,
    'batch' => ['category_id' => 2, 'move_copy' => 'c', 'assetgroup_id' => '', 'language_id' => '', 'tag' => ''],
]);
$batch = (int) value('SELECT MAX(id) FROM #__content WHERE introtext = ?', [article($id, 'introtext')]);
check('copying several articles copies the layout, too', $batch > $copy && layoutOf($batch) === layoutOf($id));
$plain = newestArticle() === $batch ? $batch - 1 : newestArticle();
check('but not for an article without one', $plain > $copy && layoutOf($plain) === null);

echo "Permissions\n";
$rules = ['core.edit' => [$group => 1], 'core.edit.own' => [$group => 1], 'core.create' => [$group => 1]];
setRules("com_content.article.$id", ['core.edit' => [$group => 0], 'core.edit.own' => [$group => 0]]);
clearCache();
$html = openArticle($manager, $id);
check('who may not edit the article cannot open it', editorPage($html) === ''
    && has(messages($html), 'Edit not permitted'), messages($html));
$token  = $manager->token(LIST_VIEW);
$answer = callTask($manager, 'article.saveContent', $token, [
    'id' => $id, 'content' => $layout('BAD'), 'revision' => 'x',
]);
check('or save it', !$answer['success'] && $manager->status === 403);
$answer = callTask($manager, 'article.versions', $token, ['id' => $id]);
check('or read its versions', !$answer['success'] && $manager->status === 403);
setRules("com_content.article.$id", $rules);
clearCache();
$options = editorOptions(openArticle($manager, $id));
check('who may edit it can open it', ($options['id'] ?? 0) === $id);
$answer = callTask($manager, 'article.saveContent', 'wrong', [
    'id' => $id, 'content' => $layout('BAD'), 'revision' => $options['revision'],
]);
check('nothing is saved without the form token', !$answer['success'] && $manager->status === 403);
$raw    = element('r1', 'html', ['code' => '<script>1</script>', 'askFirst' => false]);
$answer = saveLayout($manager, $id, page($raw), $options);
check('raw HTML needs its permission', $manager->status === 422
    && has(json_encode($answer), 'You do not have the permission for raw HTML'), json_encode($answer));
$answer = saveLayout($manager, $id, '{"schemaVersion":2,"root":[{"id":"x","type":"nothing"}]}', $options);
check('unknown content is refused', $manager->status === 422);
check('and nothing has changed', has((string) layoutOf($id), 'introTHREE') && !has((string) layoutOf($id), 'script'));
setRules('com_bootcraft', ['core.manage' => [$group => 0]]);
clearCache();
$manager->get("administrator/index.php?option=com_bootcraft&task=article.edit&id=$id");
check('without access to Bootcraft, nobody can use it', $manager->status === 403);
closeArticle($admin, $id);
sql('UPDATE #__content SET checked_out = NULL, checked_out_time = NULL');
$html = $manager->get("administrator/index.php?option=com_content&task=article.edit&id=$id");
check('the form then has no button, and says why', !has($html, 'data-bootcraft-open')
    && has($html, 'You do not have the permission to use Bootcraft'));
$manager->get(ARTICLES);
sql('UPDATE #__content SET checked_out = NULL, checked_out_time = NULL');
setRules('com_bootcraft', ['core.manage' => [$group => 1]]);
clearCache();
saveLayout($admin, $copy, page(
    $raw,
    element('t1', 'text', ['content' => '<p>Text next to a script of an admin.</p>'])
));
closeArticle($admin, $copy);
$html = saveArticle($manager, $copy, ['title' => 'Stolen', 'alias' => ''], 'article.save2copy');
$copy2 = newestArticle();
check('a copy does not pass on raw HTML to somebody without the permission', $copy2 > $copy
    && layoutOf($copy2) === null && has((string) article($copy2, 'introtext'), 'Text next to a script')
    && has(messages($html), 'The copy has the text, but not the layout'), messages($html));
sql('UPDATE #__content SET checked_out = NULL, checked_out_time = NULL');
// Joomla does not check the original, because it only copies what the form sends.
saveLayout($admin, $copy, page(element('t1', 'text', ['content' => '<p>Only for people who may edit it.</p>'])));
closeArticle($admin, $copy);
$denied = ['core.edit' => [$group => 0], 'core.edit.own' => [$group => 0]];
setRules("com_content.article.$copy", $denied);
clearCache();
$count = (int) value('SELECT COUNT(*) FROM #__content');
saveArticle($manager, $copy, ['title' => 'Read by a trick', 'alias' => ''], 'article.save2copy');
$copy3 = newestArticle();
check('who may not edit an article cannot get its text and layout as a copy', layoutOf($copy3) === null
    && !has(article($copy3, 'introtext') . article($copy3, 'fulltext'), 'Only for people'), json_encode([
        $count, article($copy3, 'title'), article($copy3, 'introtext'), layoutOf($copy3),
    ]));
setRules("com_content.article.$copy", $rules);
clearCache();
sql('UPDATE #__content SET checked_out = NULL, checked_out_time = NULL');

echo "Two people\n";
$first = editorOptions(openArticle($admin, $id));
$html  = openArticle($manager, $id);
check('an open article is reserved', editorPage($html) === '' && has(messages($html), 'has been working on'));
$second = editorOptions(openArticle($other, $id));
check('the second window saves', saveLayout($other, $id, $layout('FOUR'), $second)['success']);
$answer = saveLayout($admin, $id, $layout('FIVE'), $first);
check('the first is told, and overwrites nothing', $admin->status === 409
    && has(json_encode($answer['data']['conflict'] ?? []), 'introFOUR') && has((string) layoutOf($id), 'introFOUR'));
$answer = saveLayout($admin, $id, $layout('FIVE'), ['revision' => $answer['data']['conflict']['revision']] + $first);
check('unless that is what the user wants', $answer['success'] && has((string) layoutOf($id), 'introFIVE'));
$third = ['revision' => $answer['data']['revision']] + $first;
sql("UPDATE #__content SET introtext = '<p>Changed in between by a program.</p>' WHERE id = ?", [$id]);
$answer = saveLayout($admin, $id, $layout('SIX'), $third);
check('a text that was changed in the meantime is noticed, too', !$answer['success']
    && $admin->status === 409 && has((string) article($id, 'introtext'), 'Changed in between'));
$html = openArticle($admin, $id, 'layout');
saveLayout($admin, $id, editorPage($html), editorOptions($html));
closeArticle($admin, $id);

echo "Workflows\n";
setContentOptions(['workflow_enabled' => 1]);
$stage = value('SELECT stage_id FROM #__workflow_associations WHERE item_id = ?', [$id]);
saveArticle($admin, $id, ['title' => 'In a workflow']);
$answer = saveLayout($admin, $id, $layout('FLOW'));
check('a layout can be saved', $answer['success'] && has($visitor->get($view($id)), MARK, 'introFLOW'), json_encode(
    $answer
));
check('the article stays in its stage and published', article($id, 'state') == 1
    && value('SELECT stage_id FROM #__workflow_associations WHERE item_id = ?', [$id]) === $stage);
closeArticle($admin, $id);
$unpublish = (int) value("SELECT id FROM #__workflow_transitions WHERE title LIKE '%UNPUBLISH%' ORDER BY id LIMIT 1");
$html      = $admin->post(ARTICLES, [
    'task' => 'articles.runTransition', 'transition_id' => $unpublish, 'cid' => [$id], 'boxchecked' => 1,
    $admin->token(ARTICLES) => 1,
]);
$visitor->get($view($id));
check('a transition can unpublish it', article($id, 'state') == 0 && $visitor->status === 404, messages($html));
check('an unpublished one can be edited and stays unpublished', saveLayout($admin, $id, $layout('DRAFT'))['success']
    && article($id, 'state') == 0);
closeArticle($admin, $id);
saveArticle($admin, 0, ['title' => 'New in a workflow'], 'article.save', [
    'bootcraft_action' => 'open', 'return' => base64_encode('index.php?option=com_bootcraft&task=article.edit'),
]);
$flow = newestArticle();
check('a new article gets a stage and a layout', saveLayout($admin, $flow, $layout('FRESH'))['success']
    && value('SELECT stage_id FROM #__workflow_associations WHERE item_id = ?', [$flow]) > 0);
closeArticle($admin, $flow);
setContentOptions(['workflow_enabled' => 0]);
sql('UPDATE #__content SET state = 1 WHERE id = ?', [$id]);

echo "Who may not read the article\n";
sql('UPDATE #__content SET access = 2 WHERE id = ?', [$id]);
$visitor->get($view($id));
check('visitors get nothing', $visitor->status === 403);
setContentOptions(['show_noauth' => 1]);
$html = $visitor->get($view($id));
check('or only the intro, if the site is set to that', has($html, 'introDRAFT') && !has($html, 'hiddenDRAFT')
    && !has($html, MARK));
setContentOptions(['show_noauth' => 0]);
sql('UPDATE #__content SET access = 1 WHERE id = ?', [$id]);

echo "Joomla's cache\n";
setCaching(1);
$fresh  = $visitor->get($view($id));
$cached = $visitor->get($view($id));
$files  = glob("$directory/administrator/cache/com_content/*.php") ?: [];
check('a page from the cache has the layout and its files', $files !== []
    && has($cached, MARK, 'accordion.css', 'collapse') && main($cached) === main($fresh));
saveLayout($admin, $id, $layout('CACHED'));
closeArticle($admin, $id);
check('a saved layout is visible at once', has($visitor->get($view($id)), 'introCACHED', MARK));
$colored = element('h1', 'heading', ['text' => 'In colour', 'level' => 2]) + [
    'styles' => ['textColor' => ['base' => 'global:brand']],
];
$options = editorOptions(openArticle($admin, $id));
$design  = static fn (string $color): string => json_encode([
    'colors' => [['id' => 'brand', 'title' => 'Brand', 'value' => $color]], 'fonts' => [],
]);
$answer  = callTask($admin, 'design.save', $options['token'], ['design' => $design('#0b6b61'), 'revision' => '']);
saveLayout($admin, $id, page($colored));
$isFirst = has($visitor->get($view($id)), '--bootcraft-color-brand:#0b6b61;');
callTask($admin, 'design.save', $options['token'], [
    'design' => $design('#aa3300'), 'revision' => $answer['data']['revision'] ?? '',
]);
check('a new global colour is visible at once, too', $isFirst
    && has($visitor->get($view($id)), '--bootcraft-color-brand:#aa3300;'));
saveLayout($admin, $id, $layout('CACHED'));
closeArticle($admin, $id);
sql('DELETE FROM #__bootcraft_settings');
setOption('always');
$visitor->get($view($id));
check('Bootstrap is loaded if the options ask for it, also from the cache', has(
    $visitor->get($view($id)),
    'vendor/bootstrap/css/bootstrap.min.css'
));
setOption('auto');
setCaching(0);
check('with Cassiopeia, it is not loaded twice', !has(
    $visitor->get($view($id)),
    'vendor/bootstrap/css/bootstrap.min.css'
));

echo "The form on the website\n";
$site  = new Browser($address);
$token = $site->token('index.php?option=com_users&view=login');
$site->post('index.php?option=com_users', [
    'task' => 'user.login', 'username' => 'admin', 'password' => $password, $token => 1,
]);
$html = $site->get("index.php?option=com_content&task=article.edit&a_id=$id");
check('it locks the text', !has($html, 'name="jform[articletext]"') && has($html, 'name="jform[title]"')
    && has($html, 'You can change its text in the administration'));
$html = $site->post("index.php?option=com_content&a_id=$id", [
    'jform' => ['title' => 'From the website', 'articletext' => '<p>Lost?</p>', 'catid' => 2, 'access' => 1,
        'language' => '*', 'state' => 1, 'alias' => 'article'],
    'task'  => 'article.save', $site->token("index.php?option=com_content&task=article.edit&a_id=$id") => 1,
]);
check('everything else can be saved', article($id, 'title') === 'From the website'
    && has((string) article($id, 'introtext'), 'introCACHED') && has($visitor->get($view($id)), MARK), messages($html));

echo "Bootcraft is switched off\n";
$parts = ['the plugin' => ['bootcraft', 'plugin', 'system'], 'the component' => ['com_bootcraft', 'component', '']];

foreach ($parts as $what => $name) {
    enable($name[0], $name[1], 0, $name[2]);
    $html = $visitor->get($view($id));
    check("without $what, visitors can read everything", $visitor->status === 200 && !has($html, MARK)
        && has(main($html), '<h2>Title CACHED</h2>', 'introCACHED', '<h3>Closed CACHED</h3>', 'hiddenCACHED'));
    check('lists and feeds work', has($visitor->get($blog), 'introCACHED') && has($visitor->get($feed), 'introCACHED'));
    $html = $admin->get("administrator/index.php?option=com_content&task=article.edit&id=$id");
    check('the article has its normal form', has($html, 'name="jform[articletext]"', 'introCACHED')
        && !has($html, 'data-bootcraft-open'));
    sql('UPDATE #__content SET checked_out = NULL, checked_out_time = NULL');
    enable($name[0], $name[1], 1, $name[2]);
    check('when it is back, so is the layout', has($visitor->get($view($id)), MARK, 'introCACHED'));
}

echo "Damaged and deleted layouts\n";
$good = layoutOf($id);
sql("UPDATE #__bootcraft_articles SET content = '{broken' WHERE article_id = ?", [$id]);
$html = $visitor->get($view($id));
check('instead of a damaged layout, visitors see the text', $visitor->status === 200 && has($html, 'introCACHED')
    && !has($html, MARK));
check('the editor says so', has(openArticle($admin, $id), 'is damaged and cannot be opened'));
$html = openArticle($admin, $id, 'empty');
check('and can replace it', saveLayout($admin, $id, (string) $good, editorOptions($html))['success']
    && has($visitor->get($view($id)), MARK));
closeArticle($admin, $id);

$versions = static fn (): int => (int) value(
    "SELECT COUNT(*) FROM #__history WHERE item_id LIKE 'com_bootcraft.article.%'"
);
check('there are versions to delete', $versions() > 3);
$all = array_column(sql('SELECT id FROM #__content'), 'id');
sql('UPDATE #__content SET state = -2, checked_out = NULL, checked_out_time = NULL');
$html = $admin->post(ARTICLES, [
    'task' => 'articles.delete', 'cid' => $all, 'boxchecked' => count($all),
    $admin->token(ARTICLES . '&filter[published]=-2') => 1,
]);
check('deleting articles deletes their layouts and versions', (int) value('SELECT COUNT(*) FROM #__content') === 0
    && (int) value('SELECT COUNT(*) FROM #__bootcraft_articles') === 0 && $versions() === 0, messages($html));

// The other tests expect a site as it was.
sql('DELETE FROM #__tags WHERE id = ?', [$tag]);
sql("DELETE FROM #__fields WHERE name = 'colour'");
sql('DELETE FROM #__schemaorg');
sql("DELETE FROM #__user_profiles WHERE profile_key LIKE 'joomlatoken.%'");
setRules('com_bootcraft', []);

check('', true);
