<?php

/**
 * Tests the pages on a real Joomla site: saving, permissions, form tokens, public view and the Bootstrap setting.
 *
 * install-cycle.sh runs this. By hand, on a test site only, because it creates and changes pages, users and options:
 * php tests/joomla/pages.php <site directory> <site address> <administrator password>
 *
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

const FIXTURES = __DIR__ . '/../fixtures';
const TABLE = '#__sfpagebuilder_pages';
const LIST_VIEW = 'administrator/index.php?option=com_sfpagebuilder&view=pages';
const SAVED = ['Item saved.', 'Item successfully saved.'];

[, $directory, $address, $password] = $argv + [1 => '', '', ''];

if (!is_file("$directory/configuration.php") || $address === '' || $password === '') {
    fwrite(STDERR, "Usage: php tests/joomla/pages.php <site directory> <site address> <administrator password>\n");
    exit(1);
}

require "$directory/configuration.php";

/**
 * A browser with its own session.
 */
final class Browser
{
    /** Status of the last answer. */
    public int $status = 0;

    private readonly CurlHandle $curl;

    public function __construct(private readonly string $address)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        ]);
    }

    public function get(string $path): string
    {
        curl_setopt($this->curl, CURLOPT_HTTPGET, true);

        return $this->send($path);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function post(string $path, array $fields): string
    {
        curl_setopt_array($this->curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields)]);

        return $this->send($path);
    }

    /**
     * Opens a page and gives the name of the form token in it.
     */
    public function token(string $path): string
    {
        return preg_match('/name="([0-9a-f]{32})" value="1"/', $this->get($path), $match) ? $match[1] : '';
    }

    public function logIn(string $user, string $password): void
    {
        $html = $this->get('administrator/index.php');
        preg_match('/name="([0-9a-f]{32})" value="1"/', $html, $token);
        preg_match('/name="return" value="([^"]*)"/', $html, $return);
        $html = $this->post('administrator/index.php', [
            'username' => $user, 'passwd' => $password, 'option' => 'com_login', 'task' => 'login',
            'return' => $return[1] ?? '', $token[1] ?? '' => 1,
        ]);
        check("$user can log in", !str_contains($html, 'name="passwd"'));
    }

    private function send(string $path): string
    {
        curl_setopt($this->curl, CURLOPT_URL, "$this->address/$path");
        $html = curl_exec($this->curl);

        if (!is_string($html)) {
            throw new RuntimeException("$path: " . curl_error($this->curl));
        }

        $this->status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);

        // PHP messages and missing translations are never right, whatever is being tested.
        // The names of texts for JavaScript are fine: "COM_...":"Text".
        $wrong = '/<b>(Warning|Notice|Deprecated|Fatal error)<.{0,300}|\bCOM_SFPAGEBUILDER_\w++(?!":)/s';

        if (preg_match($wrong, $html, $match)) {
            check("$path shows no PHP message and no untranslated text", false, $match[0]);
        }

        return $html;
    }
}

function check(string $what, bool $passed, string $details = ''): void
{
    static $failed = 0;

    if ($what === '') {
        exit($failed > 0 ? 1 : 0);
    }

    $failed += $passed ? 0 : 1;
    echo $passed ? "  ok    $what\n" : "  FAIL  $what" . ($details === '' ? '' : ": $details") . "\n";
}

/**
 * The messages that Joomla shows on a page.
 */
function messages(string $html): string
{
    return preg_match('/"joomla\.messages":(\[\{.*?\}\])/', $html, $match) ? $match[1] : 'no message';
}

/**
 * @param array<int, int|string> $values
 *
 * @return list<array<string, mixed>>
 */
function sql(string $query, array $values = []): array
{
    static $db    = null;
    static $prefix = '';

    if ($db === null) {
        $config = new JConfig();
        $db     = new mysqli($config->host, $config->user, $config->password, $config->db);
        $prefix = $config->dbprefix;
        $db->set_charset('utf8mb4');
    }

    // execute_query() would be shorter, but needs PHP 8.2.
    $statement = $db->prepare(str_replace('#__', $prefix, $query));
    $statement->execute($values);
    $result = $statement->get_result();

    return $result instanceof mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function value(string $query, array $values = []): mixed
{
    $row = sql($query, $values)[0] ?? [null];

    return reset($row);
}

function column(int $id, string $name): mixed
{
    return value("SELECT $name FROM " . TABLE . ' WHERE id = ?', [$id]);
}

/**
 * @param array<string, mixed> $props
 * @param mixed[]              $children
 *
 * @return array<string, mixed>
 */
function element(string $id, string $type, array $props = [], array $children = [], int $version = 1): array
{
    return ['id' => $id, 'type' => $type, 'version' => $version, 'props' => (object) $props, 'children' => $children];
}

/**
 * @param array<string, mixed> ...$content
 */
function page(array ...$content): string
{
    return json_encode(
        ['schemaVersion' => 1, 'root' => [element('s1', 'section', [], $content)]],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
    );
}

/**
 * Opens a page in the editor.
 */
function openEditor(Browser $browser, int $id): string
{
    return $browser->get(
        "administrator/index.php?option=com_sfpagebuilder&task=page.edit&layout=builder&tmpl=component&id=$id"
    );
}

/**
 * Saves the content of a page as the editor does.
 *
 * @return array{success: bool, message: ?string, data: ?array<string, mixed>}
 */
function saveContent(Browser $browser, int $id, string $content, ?string $token = null): array
{
    if ($token === null) {
        preg_match('/"token":"([0-9a-f]{32})"/', openEditor($browser, $id), $match);
        $token = $match[1] ?? 'none';
    }

    $json = $browser->post('administrator/index.php?option=com_sfpagebuilder&format=json', [
        'task' => 'page.saveContent', 'id' => $id, 'content' => $content, $token => 1,
    ]);

    return (json_decode($json, true) ?: []) + ['success' => false, 'message' => $json, 'data' => null];
}

/**
 * The page that the editor gets.
 */
function editorPage(string $html): string
{
    preg_match('/id="sfpb-editor" data-page="([^"]*)"/', $html, $match);

    return html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_HTML5);
}

/**
 * Saves the settings of a page as the form does, and then its content as the editor does.
 *
 * @param array<string, mixed> $fields
 */
function save(Browser $browser, int $id, array $fields, ?string $token = null): string
{
    $content = $fields['content'] ?? '';
    $count   = countPages();
    unset($fields['content']);

    // This is what the "New" button and the title in the list do. It also reserves the page for the user.
    $task  = $id ? "page.edit&id=$id" : 'page.add';
    $token ??= $browser->token("administrator/index.php?option=com_sfpagebuilder&task=$task");

    $html = $browser->post("administrator/index.php?option=com_sfpagebuilder&layout=edit&id=$id", [
        'jform' => $fields + ['id' => $id, 'published' => 1, 'access' => 1, 'language' => '*'],
        'task'  => 'page.save',
        $token  => 1,
    ]);

    if ($content !== '' && ($id > 0 || countPages() > $count)) {
        saveContent($browser, $id ?: newest(), $content);
        // As the "Close" button does.
        closePage($browser, $id ?: newest());
    }

    return $html;
}

function closePage(Browser $browser, int $id): void
{
    $browser->post('administrator/index.php?option=com_sfpagebuilder', [
        'task' => 'page.cancel', 'id' => $id, $browser->token(LIST_VIEW) => 1,
    ]);
}

function newest(): int
{
    return (int) value('SELECT MAX(id) FROM ' . TABLE);
}

function countPages(): int
{
    return (int) value('SELECT COUNT(*) FROM ' . TABLE);
}

/**
 * Uses a button of the page list.
 */
function act(Browser $browser, string $task, int $id, ?string $token = null): string
{
    $token ??= $browser->token(LIST_VIEW . '&filter[published]=*');

    return $browser->post(LIST_VIEW, ['task' => "pages.$task", 'cid' => [$id], 'boxchecked' => 1, $token => 1]);
}

function has(string $html, string ...$texts): bool
{
    foreach ($texts as $text) {
        if (!str_contains($html, $text)) {
            return false;
        }
    }

    return true;
}

/**
 * @param array<string, array<int, int>> $rules Action => group => allowed.
 */
function setRules(string $asset, array $rules): void
{
    sql('UPDATE #__assets SET rules = ? WHERE name = ?', [json_encode($rules, JSON_FORCE_OBJECT), $asset]);
}

function setOption(string $setting): void
{
    sql(
        "UPDATE #__extensions SET params = JSON_SET(params, '$.load_bootstrap', ?) WHERE element = 'com_sfpagebuilder'",
        [$setting]
    );
    clearCache();
}

/**
 * Joomla keeps extensions and access levels in its cache.
 */
function clearCache(): void
{
    global $directory;

    foreach (glob("$directory/administrator/cache/{_system,com_*}/*", GLOB_BRACE) ?: [] as $file) {
        is_file($file) && unlink($file);
    }
}

$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);

echo "Saving\n";
$html = $admin->get(LIST_VIEW);
check('the empty list invites to add a page', has($html, 'No pages have been created yet.', 'page.add'));

$content = (string) file_get_contents(FIXTURES . '/pages/content.json');
save($admin, 0, ['title' => 'No token', 'content' => $content], str_repeat('0', 32));
check('a page without a valid form token is not saved', countPages() === 0);

$html = save($admin, 0, ['title' => 'First "page" & more', 'content' => $content]);
$id   = newest();
check('a page is saved', $id > 0 && has($html, 'Item saved.'), messages($html));
check('the list shows its title escaped', has($html, 'First &quot;page&quot; &amp; more'));
check('an alias is made from the title', column($id, 'alias') === 'first-page-more', (string) column($id, 'alias'));
check('defaults are part of the saved content', has((string) column($id, 'content'), '"container":"fixed"'));
check('the author is recorded', (int) column($id, 'created_by') > 0);
check('the page has its own permissions', (int) value(
    'SELECT COUNT(*) FROM #__assets a JOIN #__assets p ON p.id = a.parent_id'
        . ' WHERE a.name = ? AND p.name = ? AND a.id = ?',
    ["com_sfpagebuilder.page.$id", 'com_sfpagebuilder', column($id, 'asset_id')]
) === 1);

$before = (string) column($id, 'content');
save($admin, $id, ['title' => 'First page', 'alias' => 'first-page']);
check('the title is changed', column($id, 'title') === 'First page');
check('saving the settings does not touch the content', column($id, 'content') === $before);
check('the page is free for others after closing', column($id, 'checked_out') === null);

echo "Editor\n";
$html = openEditor($admin, $id);
check('the editor gets the saved content', editorPage($html) === $before && $before !== '');
check('and every element with its settings', has($html, '"type":"button"', '"title":"Colour"', '"template":'));
preg_match_all('#/media/com_sfpagebuilder/(?:js|css)/editor\.min\.(?:js|css)#', $html, $files);
check('its files exist', count($files[0]) === 2
    && array_filter($files[0], static fn (string $file): bool => !is_file($directory . $file)) === []);
check('the page is reserved while it is open', column($id, 'checked_out') !== null);
$answer = saveContent($admin, $id, $before);
check('saving it again changes nothing', $answer['success'] && column($id, 'content') === $before);
check('the answer holds the stored page', json_encode(
    $answer['data']['page'] ?? null
) === json_encode(json_decode($before, true)));

$other  = page(element('h1', 'heading', ['text' => '"Other" <b>text</b> <!--<script>']));
$answer = saveContent($admin, $id, $other, str_repeat('0', 32));
check('content without a valid form token is refused', $admin->status === 403 && column($id, 'content') === $before);
check('and the editor can tell that it needs a new one', !$answer['success'] && $answer['data'] === null);
$token = $visitor->token('index.php?option=com_users&view=login');
saveContent($visitor, $id, $other, $token);
check('visitors cannot save content', column($id, 'content') === $before);
preg_match('/"token":"([0-9a-f]{32})"/', openEditor($admin, $id), $match);
closePage($admin, $id);
saveContent($admin, $id, $other, $match[1]);
check('nor can anyone save a page that is not open', column($id, 'content') === $before);
$answer = saveContent($admin, $id, $other);
check('changed content is saved', $answer['success'] && column($id, 'title') === 'First page'
    && has((string) column($id, 'content'), '<b>text</b> <!--<script>'));
check('text with markup reaches the editor unharmed', editorPage(openEditor($admin, $id)) === column($id, 'content'));
saveContent($admin, $id, $before);

$attack = str_replace('"props":{}', '"props":{"<img src=x onerror=alert(1)>":1}', page());
$answer = saveContent($admin, $id, $attack);
check('content with mistakes is refused', $admin->status === 422 && column($id, 'content') === $before);
check('the answer says what and where', $answer['message'] === 'The page content has mistakes:'
    && str_starts_with($answer['data']['problems'][0]['path'] ?? '', '/root/0/props/')
    && has($answer['data']['problems'][0]['message'], 'has a setting that does not exist'), json_encode($answer));
$answer = saveContent($admin, $id, '{"schemaVersion":1,');
check('broken JSON is refused', has($answer['data']['problems'][0]['message'] ?? '', 'This is not valid JSON.')
    && column($id, 'content') === $before);
closePage($admin, $id);

$token = $admin->token('administrator/index.php?option=com_sfpagebuilder&task=page.add');
$count = countPages();
$html  = $admin->post('administrator/index.php?option=com_sfpagebuilder&layout=edit&id=0', [
    'jform' => ['id' => 0, 'title' => 'Straight to the editor', 'published' => 0, 'access' => 1, 'language' => '*'],
    'task'  => 'page.build', $token => 1,
]);
check('a new page is saved and opens in the editor', countPages() === $count + 1
    && editorPage($html) === '{"schemaVersion":1,"root":[]}', messages($html));
closePage($admin, newest());
sql('DELETE FROM ' . TABLE . ' WHERE id = ?', [newest()]);
$html = $visitor->get('index.php?option=com_sfpagebuilder&view=canvas&tmpl=component');
check('the preview gets the style sheets of the website', $visitor->status === 200
    && has($html, 'data-sfpb-canvas', 'cassiopeia/css/template', 'noindex'));

check('and nothing else', !has($html, 'First page', 'Book a table'));

echo "Requests that were made up\n";
$token = $admin->token("administrator/index.php?option=com_sfpagebuilder&task=page.edit&id=$id");
$admin->post("administrator/index.php?option=com_sfpagebuilder&layout=edit&id=$id", [
    'jform' => [
        'id' => $id, 'title' => 'First page', 'alias' => 'first-page', 'published' => 1, 'access' => 1,
        'language' => '*', 'content' => $other, 'created_by' => 999, 'asset_id' => 1, 'checked_out' => 999,
    ],
    'content' => $other, 'task' => 'page.save', $token => 1,
]);
check('the settings form changes neither the content nor the author', column($id, 'content') === $before
    && (int) column($id, 'created_by') !== 999 && (int) column($id, 'asset_id') !== 1
    && column($id, 'checked_out') === null);
preg_match('/"token":"([0-9a-f]{32})"/', openEditor($admin, $id), $match);
$admin->get('administrator/index.php?' . http_build_query([
    'option' => 'com_sfpagebuilder', 'format' => 'json', 'task' => 'page.saveContent', 'id' => $id,
    'content' => $other, $match[1] => 1,
]));
check('content is not saved from an address', $admin->status === 403 && column($id, 'content') === $before);
closePage($admin, $id);
$visitor->post('index.php?option=com_sfpagebuilder', [
    'task' => 'page.saveContent', 'id' => $id, 'content' => $other,
    $visitor->token('index.php?option=com_users&view=login') => 1,
]);
check('the website itself cannot save pages', $visitor->status === 404 && column($id, 'content') === $before);
$script = page(element('t1', 'text', ['content' => '<p onclick="alert(1)">a</p>']));
$answer = saveContent($admin, $id, $script);
check('unsafe text is refused', $admin->status === 422 && column($id, 'content') === $before);
saveContent($admin, $id, page(element('t1', 'text', ['content' => '<a href="/x"><p>a</p></a>'])));
check('text is stored as it is shown', has(
    (string) column($id, 'content'),
    json_encode('<p><a href="/x">a</a></p>', JSON_UNESCAPED_SLASHES)
));
saveContent($admin, $id, $before);
closePage($admin, $id);

echo "Settings\n";
$html = save($admin, $id, ['title' => ' <b>Broken', 'alias' => 'first-page', 'publish_up' => '2030-02-01 00:00:00',
    'publish_down' => '2030-01-01 00:00:00']);
check('settings with mistakes are refused', column($id, 'title') === 'First page');
check('what was typed is still in the form', has($html, 'Broken"'));
check('the author is still shown', has($html, 'value="Admin"'));
save($admin, $id, ['title' => ' ', 'content' => $before]);
check('a page needs a title', column($id, 'title') === 'First page');

save($admin, 0, ['title' => 'First page', 'content' => '']);
$second = newest();
check('the same title gives another alias', column($second, 'alias') === 'first-page-2');
check('a page may be empty', column($second, 'content') === '{"schemaVersion":1,"root":[]}');
$count = countPages();
$html  = save($admin, 0, ['title' => 'Other', 'alias' => 'first-page', 'content' => '']);
check('an alias that is in use is refused', countPages() === $count && has($html, 'already uses this alias'));
save($admin, 0, [
    'title' => 'Dates', 'content' => '', 'publish_up' => '2030-02-01 00:00:00', 'publish_down' => '2030-01-01 00:00:00',
]);
check('an end before the start is refused', countPages() === $count);
$html = $admin->get(LIST_VIEW . '&filter[search]=first&list[fullordering]=a.modified%20DESC');
check('the list can be searched and sorted', $admin->status === 200 && has($html, 'first-page-2'));
$html = $admin->get(LIST_VIEW . '&filter[search]=nothing&list[fullordering]=a.id;DROP%20DESC');
check('a search without results says so', $admin->status === 200 && has($html, 'No Matching Results'));
$admin->get(LIST_VIEW . '&filter[search]=');

save($admin, $second, [
    'title' => 'First page', 'alias' => 'first-page-2', 'content' => '', 'rules' => ['core.delete' => [6 => 0]],
]);
check('an administrator can change the permissions of a page', value(
    'SELECT rules FROM #__assets WHERE name = ?',
    ["com_sfpagebuilder.page.$second"]
) === '{"core.delete":{"6":0}}');

echo "Public view\n";
$body = trim((string) file_get_contents(FIXTURES . '/pages/content.html'));
$html = $visitor->get("index.php?option=com_sfpagebuilder&view=page&id=$id");
check('the page shows exactly the expected HTML', $visitor->status === 200 && has($html, $body));
check('it has the title of the page', has($html, '<title>First page</title>'));

$form  = $admin->get('administrator/index.php?option=com_menus&task=item.add&menutype=mainmenu');
$type  = base64_encode((string) json_encode([
    'id' => 0, 'title' => 'COM_SFPAGEBUILDER_PAGE_VIEW_DEFAULT_TITLE',
    'request' => ['option' => 'com_sfpagebuilder', 'view' => 'page'],
]));
preg_match('/name="([0-9a-f]{32})" value="1"/', $form, $token);
$form = $admin->post('administrator/index.php?option=com_menus&view=item&client_id=0&layout=edit&id=0', [
    'jform' => ['type' => $type, 'title' => '', 'menutype' => 'mainmenu'], 'task' => 'item.setType',
    'fieldtype' => 'type', $token[1] => 1,
]);
check('the menu item type offers the pages', has($form, 'name="jform[request][id]"', '>First page</option>'));
preg_match('/name="([0-9a-f]{32})" value="1"/', $form, $token);
$html = $admin->post('administrator/index.php?option=com_menus&view=item&client_id=0&layout=edit&id=0', [
    'jform' => [
        'id' => 0, 'title' => 'Our page', 'alias' => 'our-page', 'type' => 'component', 'menutype' => 'mainmenu',
        'link' => 'index.php?option=com_sfpagebuilder&view=page', 'request' => ['id' => $id], 'parent_id' => 1,
        'component_id' => value("SELECT extension_id FROM #__extensions WHERE element = 'com_sfpagebuilder'"),
        'published' => 1, 'access' => 1, 'language' => '*', 'browserNav' => 0, 'home' => 0,
        'params' => ['show_page_heading' => 1, 'page_heading' => 'Heading & more', 'page_title' => 'Browser title'],
    ],
    'task' => 'item.save', $token[1] => 1,
]);
check('the menu item is saved', value("SELECT link FROM #__menu WHERE alias = 'our-page'")
    === "index.php?option=com_sfpagebuilder&view=page&id=$id", messages($html));
$html = $visitor->get('index.php/our-page');
check('the page is shown through the menu item', $visitor->status === 200 && has($html, $body));
check('with the settings of the menu item', has($html, '<h1>Heading &amp; more</h1>', '<title>Browser title</title>'));

$links = page(
    element('b1', 'button', ['label' => 'A', 'link' => [
        'url' => "index.php?option=com_sfpagebuilder&view=page&id=$id", 'newTab' => false,
    ]]),
    element('b2', 'button', ['label' => 'B', 'link' => [
        'url' => "index.php?option=com_sfpagebuilder&view=page&id=$second", 'newTab' => false,
    ]]),
    element('t1', 'text', [
        'content' => "<p><a href=\"index.php?option=com_sfpagebuilder&amp;view=page&amp;id=$id\">C</a></p>",
    ]),
);
save($admin, $second, [
    'title' => 'Links', 'alias' => 'links', 'content' => $links, 'metadesc' => 'About "links"',
    'robots' => 'noindex, follow',
]);
$path = parse_url($address, PHP_URL_PATH) ?? '';
$own  = "href=\"$path/index.php/component/sfpagebuilder/page/$second-links\"";
$html = $visitor->get("index.php/component/sfpagebuilder/page/$second-links");
check('a page without a menu item has a readable address', $visitor->status === 200 && has($html, '>A</a>'));
check('links in buttons and texts are readable', substr_count($html, "href=\"$path/index.php/our-page\"") >= 3);
check('a link to a page without a menu item too', has($html, $own));
check('description and robots are set', has(
    $html,
    '<meta name="description" content="About &quot;links&quot;">',
    '<meta name="robots" content="noindex, follow">'
));
save($admin, $id, ['title' => 'First page', 'alias' => 'first-page', 'content' => $links]);
check('links do not depend on the current page', has($visitor->get('index.php/our-page'), $own));
save($admin, $id, ['title' => 'First page', 'alias' => 'first-page', 'content' => $before]);
$visitor->get('index.php/component/sfpagebuilder/page/999-nothing');
check('an unknown page gives 404', $visitor->status === 404, (string) $visitor->status);
$visitor->get('index.php?option=com_sfpagebuilder');
check('no page gives 404', $visitor->status === 404, (string) $visitor->status);

echo "Status\n";
act($admin, 'unpublish', $id, str_repeat('0', 32));
check('a status change without a valid form token is refused', (int) column($id, 'published') === 1);
$html = act($admin, 'unpublish', $id);
check('a page is unpublished', (int) column($id, 'published') === 0 && has($html, 'Page unpublished.'));
$visitor->get('index.php/our-page');
check('visitors cannot see it any more', $visitor->status === 404);
$html = act($admin, 'publish', $id);
check('a page is published', (int) column($id, 'published') === 1 && has($html, 'Page published.'));
$visitor->get('index.php/our-page');
check('visitors can see it again', $visitor->status === 200);

save($admin, 0, ['title' => 'To delete', 'content' => $content]);
$third = newest();
act($admin, 'delete', $third);
check('a page that is not in the trash is not deleted', column($third, 'id') !== null);
$html = act($admin, 'trash', $third);
check('a page is moved to the trash', (int) column($third, 'published') === -2 && has($html, 'moved to the trash'));
act($admin, 'delete', $third, str_repeat('0', 32));
check('deleting without a valid form token is refused', column($third, 'id') !== null);
$html = act($admin, 'delete', $third);
check('a page is deleted from the trash', column($third, 'id') === null && has($html, 'Page deleted.'));
check('its permissions are deleted too', (int) value(
    'SELECT COUNT(*) FROM #__assets WHERE name = ?',
    ["com_sfpagebuilder.page.$third"]
) === 0);

sql('UPDATE ' . TABLE . " SET publish_up = '2099-01-01 00:00:00' WHERE id = ?", [$id]);
$visitor->get('index.php/our-page');
check('a page is hidden before its start', $visitor->status === 404);
sql('UPDATE ' . TABLE . " SET publish_up = NULL, publish_down = '2020-01-01 00:00:00' WHERE id = ?", [$id]);
$visitor->get('index.php/our-page');
check('and after its end', $visitor->status === 404);
sql('UPDATE ' . TABLE . ' SET publish_down = NULL, access = 2 WHERE id = ?', [$id]);
$html = $visitor->get('index.php/our-page');
check('the access level is respected', $visitor->status === 403 && !str_contains($html, 'Book a table'));
sql('UPDATE ' . TABLE . ' SET access = 1 WHERE id = ?', [$id]);

echo "Permissions\n";
exec(sprintf(
    'php %s user:add --username=manager --name=Manager --password=%s --email=m@example.test'
        . ' --usergroup=Manager -n 2>&1',
    escapeshellarg("$directory/cli/joomla.php"),
    escapeshellarg($password)
), $output);
$managerId = (int) value("SELECT id FROM #__users WHERE username = 'manager'");
$manager   = new Browser($address);
$manager->logIn('manager', $password);

$html = $visitor->get(LIST_VIEW);
check('visitors have to log in to see the list', !str_contains($html, 'first-page') && has($html, 'name="passwd"'));
$html = $manager->get(LIST_VIEW);
check('a user without access to the component is refused', $manager->status === 403, (string) $manager->status);

$token = $manager->token('administrator/index.php');
$count = countPages();
save($manager, 0, ['title' => 'Refused', 'content' => ''], $token);
act($manager, 'unpublish', $id, $token);
check('nor can this user save or change anything', countPages() === $count && (int) column($id, 'published') === 1);

$deny = ['core.create' => [6 => 0], 'core.edit' => [6 => 0], 'core.edit.own' => [6 => 0],
    'core.edit.state' => [6 => 0], 'core.delete' => [6 => 0]];
setRules('com_sfpagebuilder', ['core.manage' => [6 => 1]] + $deny);
$html = $manager->get(LIST_VIEW);
check('a user with access only sees the list', $manager->status === 200 && has($html, 'first-page'));
check('without buttons and links to change pages', !preg_match('/page\.(add|edit)|pages\.(unpublish|trash)/', $html));
preg_match('/name="([0-9a-f]{32})" value="1"/', $html, $match);
$token = $match[1] ?? '';
save($manager, 0, ['title' => 'Refused', 'content' => ''], $token);
check('creating is refused', countPages() === $count);
save($manager, $id, ['title' => 'Refused', 'content' => ''], $token);
check('editing is refused', column($id, 'title') === 'First page');
$stored = column($id, 'content');
saveContent($manager, $id, $other, $token);
$html = openEditor($manager, $id);
check('the editor does not open either', editorPage($html) === '' && column($id, 'content') === $stored);
$manager->get("administrator/index.php?option=com_sfpagebuilder&task=page.edit&id=$id");
$html = $manager->get("administrator/index.php?option=com_sfpagebuilder&view=page&layout=edit&id=$id");
check('the form does not open', !str_contains($html, 'jform[title]') && column($id, 'checked_out') === null);
act($manager, 'unpublish', $id, $token);
check('changing the status is refused', (int) column($id, 'published') === 1);
sql('UPDATE ' . TABLE . ' SET published = -2 WHERE id = ?', [$second]);
act($manager, 'delete', $second, $token);
check('deleting is refused', column($second, 'id') !== null);
sql('UPDATE ' . TABLE . ' SET published = 1 WHERE id = ?', [$second]);

// In Joomla, a page can take away what the component allows, but not the other way round.
setRules('com_sfpagebuilder', ['core.manage' => [6 => 1], 'core.edit' => [6 => 1], 'core.edit.state' => [6 => 0]]);
save($manager, $second, ['title' => 'Links by manager', 'alias' => 'links', 'content' => $links, 'published' => 0]);
check('a group with the permission can edit', column($second, 'title') === 'Links by manager');
check('without changing the status', (int) column($second, 'published') === 1);
setRules("com_sfpagebuilder.page.$second", ['core.edit' => [6 => 0], 'core.edit.own' => [6 => 0]]);
save($manager, $second, ['title' => 'Refused', 'content' => ''], $manager->token(LIST_VIEW));
check('a single page can be closed to a group', column($second, 'title') === 'Links by manager');
setRules('com_sfpagebuilder', ['core.manage' => [6 => 1], 'core.create' => [6 => 1], 'core.edit.own' => [6 => 1],
    'core.edit' => [6 => 0], 'core.edit.state' => [6 => 0], 'core.delete' => [6 => 0]]);
save($manager, 0, ['title' => 'Own page', 'content' => '']);
$own = newest();
check('a user may create pages', column($own, 'title') === 'Own page'
    && (int) column($own, 'created_by') === $managerId);
check('but not publish them without the permission', (int) column($own, 'published') === 0);
save($manager, $own, ['title' => 'Own page 2', 'content' => '', 'rules' => ['core.edit.state' => [6 => 1]]]);
check('and edit them', column($own, 'title') === 'Own page 2' && (int) column($own, 'published') === 0);
check('but not change their permissions', !str_contains((string) value(
    'SELECT rules FROM #__assets WHERE name = ?',
    ["com_sfpagebuilder.page.$own"]
), 'edit.state":{"6'));
save($manager, $id, ['title' => 'Refused', 'content' => $other], $manager->token(LIST_VIEW));
check('and not edit pages of others', column($id, 'title') === 'First page' && column($id, 'content') === $stored);
openEditor($manager, $own);
setRules("com_sfpagebuilder.page.$own", ['core.edit.own' => [6 => 0]]);
$answer = saveContent($manager, $own, $other, $manager->token(LIST_VIEW));
check('a permission that is withdrawn counts at once', $manager->status === 403 && column($own, 'content') !== $other
    && $answer['data'] === ['problems' => []], json_encode($answer));
setRules("com_sfpagebuilder.page.$own", []);

echo "Text filters\n";
$text = static fn (string $a, string $b): string => page(
    element('t1', 'text', ['content' => $a]),
    element('t2', 'text', ['content' => $b])
);
$settings = (string) value("SELECT params FROM #__extensions WHERE element = 'com_config'");
$filters  = json_decode($settings, true);

foreach ([1, 6] as $group) {
    $filters['filters'][$group] = ['filter_type' => 'NH', 'filter_tags' => '', 'filter_attributes' => ''];
}

sql("UPDATE #__extensions SET params = ? WHERE element = 'com_config'", [json_encode($filters)]);
clearCache();
save($admin, $own, ['title' => 'Own page 2', 'content' => $text('<p><b>Admin</b></p>', '<p><b>Admin</b></p>')]);
check('an administrator may use formatted text', has((string) column($own, 'content'), '<p><b>Admin</b></p>'));
save($manager, $own, ['title' => 'Own page 2', 'content' => $text('<p><b>Admin</b></p>', '<p><b>Manager</b></p>')]);
$content = json_decode((string) column($own, 'content'), true)['root'][0]['children'];
check("Joomla's filter applies to changed text", $content[1]['props']['content'] === 'Manager', json_encode($content));
check('and leaves unchanged text alone', $content[0]['props']['content'] === '<p><b>Admin</b></p>');
sql("UPDATE #__extensions SET params = ? WHERE element = 'com_config'", [$settings]);
clearCache();

echo "Missing add-ons and damaged content\n";
$faq   = element('q1', 'vendor/faq', ['items' => ['One'], 'open' => true, 'colors' => (object) []], [], 4);
$saved = page($faq, element('h1', 'heading', ['text' => 'Visible']));
sql('UPDATE ' . TABLE . ' SET content = ? WHERE id = ?', [$saved, $second]);
$html = $visitor->get("index.php/component/sfpagebuilder/page/$second-links");
check('the rest of the page is still shown', $visitor->status === 200 && has($html, 'Visible</h'));
$html = $admin->get("administrator/index.php?option=com_sfpagebuilder&task=page.edit&id=$second");
check('the editor names the missing element', has($html, 'vendor/faq', 'an add-on is missing or disabled'));
save($admin, $second, ['title' => 'Links', 'alias' => 'links', 'content' => str_replace('Visible', 'Changed', $saved)]);
$after = (string) column($second, 'content');
$kept  = (string) json_encode($faq, JSON_UNESCAPED_SLASHES);
check('the page can be edited and keeps the element', has($after, 'Changed', $kept));
check('the editor gets it unchanged', has(editorPage(openEditor($admin, $second)), $kept));
$answer = saveContent($admin, $second, str_replace('One', 'Two', $after));
check('the missing element itself cannot be changed', column($second, 'content') === $after
    && has($answer['data']['problems'][0]['message'] ?? '', 'An element is not available on this site.'));
sql('UPDATE ' . TABLE . " SET content = '{broken' WHERE id = ?", [$second]);
$html = $visitor->get("index.php/component/sfpagebuilder/page/$second-links");
check('damaged content gives a neutral error', $visitor->status === 500
    && has($html, 'This page cannot be shown at the moment.') && !str_contains($html, 'Not valid JSON'));
$html = $admin->get("administrator/index.php?option=com_sfpagebuilder&task=page.edit&id=$second");
check('the administrator is told', has($html, 'content of this page is damaged'));
$html = openEditor($admin, $second);
check('the editor shows the damaged content instead of opening', has($html, '{broken</textarea>', 'empty=1')
    && editorPage($html) === '');
$html = $admin->get(
    "administrator/index.php?option=com_sfpagebuilder&view=page&layout=builder&tmpl=component&empty=1&id=$second"
);
check('it can start again with an empty page', editorPage($html) === '{"schemaVersion":1,"root":[]}'
    && column($second, 'content') === '{broken');
preg_match('/"token":"([0-9a-f]{32})"/', $html, $match);
saveContent($admin, $second, $links, $match[1] ?? 'none');
closePage($admin, $second);
check('and repairs it', json_decode((string) column($second, 'content')) !== null);

echo "Bootstrap CSS setting\n";
$sheets = static function () use ($visitor): array {
    $html = $visitor->get('index.php/our-page');
    preg_match_all('/<link[^>]+href="([^"?]+\.css)[^"]*"[^>]*rel="stylesheet"/', $html, $links);

    return array_map(static fn (string $link): string => basename(dirname($link)) . '/' . basename($link), $links[1]);
};
$bootstrap = static fn (array $sheets): array => array_keys(preg_grep('#^(bootstrap|css)/bootstrap#', $sheets) ?: []);
check('Cassiopeia has Bootstrap, so automatic does not load it', $sheets() !== [] && $bootstrap($sheets()) === []);
setOption('always');
check('always loads it once and before the template', $bootstrap($sheets()) === [0], implode(', ', $sheets()));
setOption('never');
check('never does not load it', $bootstrap($sheets()) === []);

// A template without Bootstrap, made for this test.
mkdir("$directory/templates/sfpbplain");
file_put_contents("$directory/templates/sfpbplain/plain.css", 'body { color: #222; } .container { width: auto; }');
file_put_contents("$directory/templates/sfpbplain/index.php", <<<'TEMPLATE'
    <?php
    defined('_JEXEC') or die;
    $this->getWebAssetManager()->registerAndUseStyle('sfpbplain', 'templates/sfpbplain/plain.css');
    if (is_file(__DIR__ . '/old.css')) {
        $this->addStyleSheet(\Joomla\CMS\Uri\Uri::root(true) . '/templates/sfpbplain/old.css?1');
    }
    ?><!DOCTYPE html><html><head><jdoc:include type="metas"/><jdoc:include type="styles"/></head>
    <body><jdoc:include type="component"/></body></html>
    TEMPLATE);
file_put_contents(
    "$directory/templates/sfpbplain/templateDetails.xml",
    '<?xml version="1.0"?><extension type="template" client="site"><name>sfpbplain</name></extension>'
);
sql("INSERT INTO #__extensions 
    (name, type, element, folder, client_id, enabled, access, manifest_cache, params, custom_data)
    VALUES ('sfpbplain', 'template', 'sfpbplain', '', 0, 1, 1, '{}', '{}', '')");
$home = value('SELECT id FROM #__template_styles WHERE client_id = 0 AND home = 1');
sql('UPDATE #__template_styles SET home = 0 WHERE id = ?', [$home]);
sql("INSERT INTO #__template_styles (template, client_id, home, title, inheritable, parent, params)
    VALUES ('sfpbplain', 0, 1, 'Plain', 0, '', '{}')");
clearCache();

check('never does not load it here either', $sheets() === ['sfpbplain/plain.css'], implode(', ', $sheets()));
setOption('auto');
check('automatic loads it before a template without it', $bootstrap($sheets()) === [0] && count($sheets()) === 2);
copy("$directory/media/vendor/bootstrap/css/bootstrap.css", "$directory/templates/sfpbplain/old.css");
check('automatic finds Bootstrap in an older template', $bootstrap($sheets()) === [], implode(', ', $sheets()));
setOption('always');
check('always loads it here too', $bootstrap($sheets()) === [0]);

sql('DELETE FROM #__template_styles WHERE template = ?', ['sfpbplain']);
sql('DELETE FROM #__extensions WHERE element = ?', ['sfpbplain']);
sql('UPDATE #__template_styles SET home = 1 WHERE id = ?', [$home]);
array_map('unlink', glob("$directory/templates/sfpbplain/*") ?: []);
rmdir("$directory/templates/sfpbplain");
sql("DELETE FROM #__menu WHERE alias = 'our-page'");
setOption('auto');

check('', true);
