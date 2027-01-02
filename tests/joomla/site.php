<?php

/**
 * What the tests on a real Joomla site have in common: a browser, the database, and pages.
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

const FIXTURES = __DIR__ . '/../fixtures';
const TABLE = '#__bootcraft_pages';
const LIST_VIEW = 'administrator/index.php?option=com_bootcraft&view=pages';

/**
 * Reads the arguments of a test.
 *
 * @param string[] $argv
 *
 * @return array{string, string, string} Directory of the site, its address, and the password of "admin".
 */
function site(array $argv): array
{
    [$file, $directory, $address, $password] = $argv + ['', '', '', ''];

    if (!is_file("$directory/configuration.php") || $address === '' || $password === '') {
        fwrite(STDERR, "Usage: php $file <site directory> <site address> <administrator password>\n");
        exit(1);
    }

    require_once "$directory/configuration.php";

    return [$directory, $address, $password];
}

/**
 * A browser with its own session.
 */
final class Browser
{
    /** Status of the last answer. */
    public int $status = 0;

    /** Headers of the last answer, one on each line. */
    public string $headers = '';

    private readonly CurlHandle $curl;

    public function __construct(private readonly string $address)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HEADERFUNCTION => function (CurlHandle $curl, string $line): int {
                // After a redirect, a new answer starts.
                $this->headers = (str_starts_with($line, 'HTTP/') ? '' : $this->headers) . $line;

                return strlen($line);
            },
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
     * Prepares a form that curl_multi_exec() can send together with others.
     *
     * @param array<string, mixed> $fields
     */
    public function prepare(string $path, array $fields): CurlHandle
    {
        curl_setopt_array($this->curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_URL => "$this->address/$path",
        ]);

        return $this->curl;
    }

    /**
     * Sends a form with a file.
     *
     * @param array<string, string|int> $fields
     */
    public function upload(string $path, array $fields, string $name, string $content): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'bootcraft');
        file_put_contents($file, $content);
        curl_setopt_array($this->curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields + [$name => new CURLFile($file, '', 'element.json')],
        ]);
        $html = $this->send($path);
        unlink($file);

        return $html;
    }

    /**
     * The address that an answer leads to, without going there.
     *
     * @param array<string, mixed>|null $fields Sends a form if given.
     */
    public function locationOf(string $path, ?array $fields = null): string
    {
        curl_setopt($this->curl, CURLOPT_FOLLOWLOCATION, false);
        $fields === null ? $this->get($path) : $this->post($path, $fields);
        curl_setopt($this->curl, CURLOPT_FOLLOWLOCATION, true);

        return (string) curl_getinfo($this->curl, CURLINFO_REDIRECT_URL);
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
        check("$user can log in", $this->status === 200 && !str_contains($html, 'name="passwd"'));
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
        $wrong = '/<b>(Warning|Notice|Deprecated|Fatal error)<.{0,300}|\bCOM_BOOTCRAFT_\w++(?!":)/s';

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
        ['schemaVersion' => 2, 'root' => [element('s1', 'section', [], $content)]],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
    );
}

/**
 * Opens a page in the editor.
 */
function openEditor(Browser $browser, int $id): string
{
    return $browser->get(
        "administrator/index.php?option=com_bootcraft&task=page.edit&layout=builder&tmpl=component&id=$id"
    );
}

/**
 * Saves the content of a page as the editor does.
 *
 * @param string|null $revision What the user has seen last. By default, it is what is stored now.
 *
 * @return array{success: bool, message: ?string, data: ?array<string, mixed>}
 */
function saveContent(
    Browser $browser,
    int $id,
    string $content,
    ?string $token = null,
    ?string $revision = null
): array {
    if ($token === null) {
        preg_match('/"token":"([0-9a-f]{32})"/', openEditor($browser, $id), $match);
        $token = $match[1] ?? 'none';
    }

    $json = $browser->post('administrator/index.php?option=com_bootcraft&format=json', [
        'task' => 'page.saveContent', 'id' => $id, 'content' => $content, $token => 1,
        'revision' => $revision ?? hash('xxh128', (string) column($id, 'content')),
    ]);

    return (json_decode($json, true) ?: []) + ['success' => false, 'message' => $json, 'data' => null];
}

/**
 * Calls a task that answers with JSON, as the editor does.
 *
 * @param array<string, int|string> $fields
 *
 * @return array{success: bool, message: ?string, data: ?array<string, mixed>}
 */
function callTask(Browser $browser, string $task, string $token, array $fields = []): array
{
    $json = $browser->post(
        'administrator/index.php?option=com_bootcraft&format=json',
        ['task' => $task, $token => 1] + $fields
    );

    return (json_decode($json, true) ?: []) + ['success' => false, 'message' => $json, 'data' => null];
}

/**
 * The options of the editor.
 *
 * @return array<string, mixed>
 */
function editorOptions(string $html): array
{
    preg_match('~<script type="application/json" class="joomla-script-options new">(.*?)</script>~s', $html, $match);

    return json_decode($match[1] ?? '', true)['com_bootcraft.editor'] ?? [];
}

/**
 * The page that the editor gets.
 */
function editorPage(string $html): string
{
    preg_match('/id="bootcraft-editor" data-page="([^"]*)"/', $html, $match);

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
    $token ??= $browser->token("administrator/index.php?option=com_bootcraft&task=$task");

    $html = $browser->post("administrator/index.php?option=com_bootcraft&layout=edit&id=$id", [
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
    $browser->post('administrator/index.php?option=com_bootcraft', [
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
        "UPDATE #__extensions SET params = JSON_SET(params, '$.load_bootstrap', ?) WHERE element = 'com_bootcraft'",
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

/**
 * Makes the website multilingual, or back again.
 */
function setMultilingual(bool $isOn): void
{
    sql(
        "UPDATE #__extensions SET enabled = ? WHERE type = 'plugin' AND folder = 'system'"
            . " AND element = 'languagefilter'",
        [(int) $isOn]
    );
    sql("DELETE FROM #__languages WHERE lang_code = 'da-DK'");
    sql("DELETE FROM #__menu WHERE alias LIKE 'home-bootcraft-%'");
    sql("DELETE FROM #__modules WHERE title = 'Languages for the test'");
    sql('DELETE FROM #__modules_menu WHERE moduleid NOT IN (SELECT id FROM #__modules)');

    if ($isOn) {
        sql("INSERT INTO #__languages (asset_id, lang_code, title, title_native, sef, image, description, metadesc,"
            . " sitename, published, access, ordering)"
            . " VALUES (0, 'da-DK', 'Danish', 'Dansk', 'da', 'da_dk', '', '', '', 1, 1, 2)");

        foreach (['en-GB', 'da-DK'] as $language) {
            $home = sql("SELECT * FROM #__menu WHERE home = 1 AND client_id = 0 AND language = '*'")[0];
            $home = ['alias' => "home-bootcraft-$language", 'language' => $language, 'menutype' => 'home'] + $home;
            unset($home['id']);
            sql('INSERT INTO #__menu (`' . implode('`, `', array_keys($home)) . '`) VALUES ('
                . implode(', ', array_fill(0, count($home), '?')) . ')', array_values($home));
        }

        sql("INSERT INTO #__modules"
            . " (title, module, position, published, access, showtitle, params, client_id, language)"
            . " VALUES ('Languages for the test', 'mod_languages', 'sidebar-right', 1, 1, 0, '{}', 0, '*')");
        sql('INSERT INTO #__modules_menu (moduleid, menuid) SELECT MAX(id), 0 FROM #__modules');
    }

    clearCache();
}
