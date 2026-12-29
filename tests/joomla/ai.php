<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

/**
 * Tests AI access on a real Joomla site: connecting, permissions, pages, and withdrawing access.
 *
 * install-cycle.sh runs this after pages.php. By hand, on a test site only, because it creates and changes pages, users
 * and options: php tests/joomla/ai.php <site directory> <site address> <administrator password>
 */

require __DIR__ . '/site.php';

const CALLBACK = 'http://localhost:9999/callback';
const AI_VIEW = 'administrator/index.php?option=com_sfpagebuilder&view=ai';
const API = 'api/index.php/v1/sfpagebuilder';

/**
 * An AI app. It knows only the address that the user has entered.
 */
final class App
{
    public int $status = 0;

    /** @var array<string, string> */
    public array $headers = [];

    public string $clientId = '';

    public string $refreshKey = '';

    private string $key = '';

    private string $verifier;

    /** @var array<string, mixed> */
    private array $server = [];

    public function __construct(private readonly string $address, private readonly string $name = 'Test <b>app</b>')
    {
        $this->verifier = bin2hex(random_bytes(32));
    }

    /**
     * Finds everything out as the protocol describes, and gives the address where the user has to go.
     */
    public function start(): string
    {
        $this->send('POST', "$this->address/mcp", '{}');
        preg_match('/resource_metadata="([^"]+)"/', $this->headers['www-authenticate'] ?? '', $match);
        $resource     = $this->send('GET', $match[1] ?? '');
        $issuer       = $resource['authorization_servers'][0];
        $this->server = $this->send('GET', "$issuer/.well-known/openid-configuration");

        if ($resource['resource'] !== "$this->address/mcp" || $this->server['issuer'] !== $issuer) {
            throw new RuntimeException('The metadata does not fit');
        }

        $client = $this->send('POST', $this->server['registration_endpoint'], (string) json_encode([
            'client_name' => $this->name, 'redirect_uris' => ['http://localhost/callback'],
        ]));
        $this->clientId = $client['client_id'];

        return $this->server['authorization_endpoint'] . '?' . http_build_query([
            'response_type' => 'code', 'client_id' => $this->clientId, 'redirect_uri' => CALLBACK, 'state' => 'a b',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256', 'resource' => "$this->address/mcp", 'scope' => 'pages:read pages:draft',
        ]);
    }

    /**
     * @param string $url Where the browser of the user was sent.
     *
     * @return array<string, mixed>
     */
    public function finish(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $answer);

        if (!str_starts_with($url, CALLBACK) || $answer['state'] !== 'a b' || $answer['iss'] !== $this->address) {
            throw new RuntimeException("Unexpected answer: $url");
        }

        return $this->exchange(['grant_type' => 'authorization_code', 'code' => $answer['code'] ?? '',
            'code_verifier' => $this->verifier, 'redirect_uri' => CALLBACK]);
    }

    /**
     * @param array<string, string> $fields
     *
     * @return array<string, mixed>
     */
    public function exchange(array $fields): array
    {
        $keys = $this->send('POST', $this->server['token_endpoint'], http_build_query(
            $fields + ['client_id' => $this->clientId, 'resource' => "$this->address/mcp"]
        ), ['Content-Type: application/x-www-form-urlencoded']);
        $this->key        = $keys['access_token'] ?? $this->key;
        $this->refreshKey = $keys['refresh_token'] ?? $this->refreshKey;

        return $keys;
    }

    /**
     * @param array<string, mixed> $params
     * @param string[]             $headers
     *
     * @return array<string, mixed>
     */
    public function ask(string $method, array $params = [], array $headers = []): array
    {
        $params['_meta'] = [
            'io.modelcontextprotocol/protocolVersion'    => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => new stdClass(),
        ];

        return $this->send('POST', "$this->address/mcp", (string) json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params,
        ]), [...$headers, "Authorization: Bearer $this->key", 'MCP-Protocol-Version: 2026-07-28',
            "Mcp-Method: $method", 'Mcp-Name: ' . ($params['name'] ?? '')]);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed> What the tool returns. "refused" holds the reason if it did nothing.
     */
    public function use(string $tool, array $arguments = []): array
    {
        $answer = $this->ask('tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);
        $text   = $answer['result']['content'][0]['text'] ?? (string) json_encode($answer);

        return ($answer['result']['isError'] ?? true) ? ['refused' => $text] : json_decode($text, true);
    }

    /**
     * @param string[] $headers
     *
     * @return array<string, mixed>
     */
    public function send(string $method, string $url, string $body = '', array $headers = []): array
    {
        $this->headers = [];
        $curl          = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers + [99 => 'Accept: application/json, text/event-stream'],
            CURLOPT_HEADERFUNCTION => function ($curl, string $line): int {
                [$name, $value] = explode(':', $line, 2) + [1 => ''];
                $this->headers[strtolower($name)] = trim($value);

                return strlen($line);
            },
        ] + ($method === 'POST' ? [CURLOPT_POSTFIELDS => $body] : []));
        $answer       = (string) curl_exec($curl);
        $this->status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if (preg_match('/<b>(Warning|Notice|Deprecated|Fatal error)<.{0,300}/s', $answer, $match)) {
            check("$url shows no PHP message", false, $match[0]);
        }

        return json_decode($answer, true) ?: ['text' => $answer];
    }
}

/**
 * The hidden fields of the consent screen.
 *
 * @return array<string, string>
 */
function question(string $html): array
{
    preg_match('/name="request" value="([^"]*)"/', $html, $request);
    preg_match('/name="([0-9a-f]{32})" value="1"/', $html, $token);

    return ['request' => $request[1] ?? '', $token[1] ?? 'none' => '1'];
}

/**
 * Connects an app as a user does.
 *
 * @return array<string, mixed> The keys.
 */
function connect(App $app, Browser $browser, string $access): array
{
    global $address;

    $html = $browser->get(substr($app->start(), strlen($address) + 1));
    $url  = $browser->locationOf(AI_VIEW, question($html) + ['task' => 'ai.allow', 'access' => $access]);

    return str_starts_with($url, CALLBACK) ? $app->finish($url) : ['error' => $url];
}

function setAccess(int $value): void
{
    sql(
        "UPDATE #__extensions SET params = JSON_SET(params, '$.ai_access', ?) WHERE element = 'com_sfpagebuilder'"
            . " AND type = 'component'",
        [$value]
    );
    clearCache();
}

function connections(): int
{
    return (int) value('SELECT COUNT(*) FROM #__sfpagebuilder_connections');
}

[$directory, $address, $password] = site($argv);

$base  = "$address/" . API;
$admin = new Browser($address);
$admin->logIn('admin', $password);

echo "AI access is off by default\n";
$app = new App($base);

foreach (['mcp', 'oauth/register', 'oauth/token', '.well-known/openid-configuration'] as $path) {
    $app->send($path[0] === '.' ? 'GET' : 'POST', "$base/$path");
    check("$path is closed", $app->status === 403, (string) $app->status);
}

$html = $admin->get(AI_VIEW);
check('the screen says so', has($html, 'AI access is switched off') && !has($html, $base));
setRules('com_sfpagebuilder', []);
setAccess(1);
$html = $admin->get(AI_VIEW);
check('then it shows the address', has($html, "value=\"$base/mcp\"", 'No app is connected.'));
check('the page list leads there', has($admin->get(LIST_VIEW), 'view=ai'));

echo "Connecting\n";
$path    = substr($app->start(), strlen($address) + 1);
$visitor = new Browser($address);
$html    = $visitor->get($path);
check('the user has to log in first', has($html, 'name="passwd"') && !has($html, 'ai.allow'));
preg_match('/name="([0-9a-f]{32})" value="1"/', $html, $token);
preg_match('/name="return" value="([^"]*)"/', $html, $return);
$html = $visitor->post('administrator/index.php', [
    'username' => 'admin', 'passwd' => $password, 'option' => 'com_login', 'task' => 'login',
    'return' => $return[1], $token[1] => 1,
]);
check('and then sees the question', has($html, 'value="ai.allow"', 'The app acts as Admin'));
check('with the name of the app escaped', has($html, 'Test &lt;b&gt;app&lt;/b&gt;') && !has($html, 'Test <b>'));
check('and where the access goes', has($html, 'localhost</strong>', 'program on your own computer'));

preg_match_all('/^(x-frame-options|content-security-policy): (.*)$/mi', $visitor->headers, $headers);
check('no other website can show the question inside its own', in_array('DENY', array_map('trim', $headers[2]), true)
    && has(implode($headers[2]), "frame-ancestors 'none'"), implode($headers[0]));

$fields = question($html);
$url    = $visitor->locationOf(AI_VIEW, ['task' => 'ai.deny'] + $fields);
check('the user can say no', str_starts_with($url, CALLBACK . '?error=access_denied') && connections() === 0, $url);
$fake = ['request' => $fields['request'], 'task' => 'ai.allow', 'access' => 'pages:draft'];
$visitor->locationOf(AI_VIEW, $fake);
check('nothing is allowed without a valid form token', connections() === 0);
$visitor->locationOf(AI_VIEW . '&' . http_build_query($fake + $fields));
check('nor from an address', connections() === 0);
$url = $visitor->locationOf(AI_VIEW, ['task' => 'ai.allow', 'access' => 'everything'] + $fields);
check('nor something that does not exist', connections() === 0 && !str_contains($url, 'code='));
$html = $admin->get(API . '/oauth/authorize?client_id=x&redirect_uri=https://evil.example/&response_type=code');
check('a wrong request is explained and leads nowhere', has($html, 'not registered here') && !has($html, 'ai.allow'));

$keys = $app->finish($visitor->locationOf(AI_VIEW, ['task' => 'ai.allow', 'access' => 'pages:draft'] + $fields));
check('the app gets its keys', ($keys['scope'] ?? '') === 'pages:read pages:draft', json_encode($keys));
check('no key is stored', (int) value(
    'SELECT COUNT(*) FROM #__sfpagebuilder_keys WHERE fingerprint IN (?, ?)',
    [$keys['access_token'], $keys['refresh_token']]
) === 0);
$answer = $app->ask('server/discover');
check('it finds the server', ($answer['result']['supportedVersions'][0] ?? '') === '2026-07-28');
$tools = array_column($app->ask('tools/list')['result']['tools'], 'name');
check('and the tools that were allowed', in_array('create_page', $tools) && !in_array('set_page_status', $tools));

echo "Pages\n";
$count   = countPages();
$content = json_decode((string) file_get_contents(FIXTURES . '/pages/content.json'), true)['root'];
$page    = $app->use('create_page', [
    'title' => 'Made by AI "1"', 'description' => 'About & more', 'elements' => $content,
]);
$id = (int) ($page['id'] ?? 0);
check('the app creates a page', countPages() === $count + 1 && $id === newest(), json_encode($page));
check('it is not published', (int) column($id, 'published') === 0 && $page['status'] === 'unpublished');
check('it belongs to the user', (int) column($id, 'created_by') === (int) value(
    "SELECT id FROM #__users WHERE username = 'admin'"
));
check('it has its own permissions', (int) column($id, 'asset_id') > 0);
check('settings are saved', column($id, 'metadesc') === 'About & more' && column($id, 'alias') === 'made-by-ai-1');
check('the address is the readable one', str_ends_with($page['url'], "page/$id-made-by-ai-1"), $page['url']);
$preview = $app->use('preview_page', ['id' => $id]);
check('the preview is what visitors would get', $preview['html'] === trim(
    (string) file_get_contents(FIXTURES . '/pages/content.html')
));
$html = openEditor($admin, $id);
check('the page opens in the visual editor', editorPage($html) === column($id, 'content') && editorPage($html) !== '');

$edit = ['id' => $id, 'revision' => $page['revision']];
$text = $app->use('change_page', $edit + ['title' => 'Lost'])['refused'] ?? '';
check('the app cannot change it while it is open', has($text, 'open in the editor (by Admin)'), $text);
closePage($admin, $id);

$answer = $app->use('edit_elements', $edit + ['operations' => [
    ['op' => 'add', 'element' => ['type' => 'section', 'children' => [
        ['type' => 'text', 'props' => ['content' => '<a href="/x"><p>Added by AI</p></a>']],
    ]]],
]]);
check('the app adds an element and gets what was stored', has(
    json_encode($answer, JSON_UNESCAPED_SLASHES),
    '<p><a href=\"/x\">Added by AI</a></p>'
) && has((string) column($id, 'content'), 'Added by AI'));
check('nothing else changed', column($id, 'title') === 'Made by AI "1"' && column($id, 'metadesc') === 'About & more');
$text = $app->use('change_page', $edit + ['title' => 'Lost'])['refused'] ?? '';
check('it cannot overwrite a newer version', has($text, 'has changed since you read it'), $text);

$edit['revision'] = $answer['revision'];
$before           = (string) column($id, 'content');
$text = $app->use('change_page', $edit + ['elements' => [
    ['type' => 'section', 'children' => [['type' => 'text', 'props' => ['content' => '<p onclick="a()">x</p>']]]],
]])['refused'] ?? '';
check('unsafe text is refused as in the editor', has($text, '/root/0/children/0/props/content')
    && column($id, 'content') === $before, $text);
$text = $app->use('change_page', $edit + ['title' => ' '])['refused'] ?? '';
check('so are settings with mistakes', $text !== '' && column($id, 'title') === 'Made by AI "1"', $text);
$answer = $app->use('change_page', $edit + ['title' => 'Renamed', 'alias' => 'renamed']);
check('the title can be changed', column($id, 'title') === 'Renamed' && column($id, 'content') === $before
    && column($id, 'alias') === 'renamed' && column($id, 'metadesc') === 'About & more');
$answer = $app->use('list_pages', ['search' => 'Renamed']);
check('the page can be found', $answer['total'] === 1 && $answer['pages'][0]['id'] === $id, json_encode($answer));
$text = $app->use('get_page', ['id' => 99999])['refused'] ?? '';
check('an unknown page is reported', has($text, 'no page with the id 99999'), $text);

echo "Publishing\n";
$text = $app->use('set_page_status', ['id' => $id, 'status' => 'published'])['refused'] ?? '';
check('the app cannot publish', has($text, 'not allowed you to publish')
    && (int) column($id, 'published') === 0, $text);
act($admin, 'publish', $id);
$edit['revision'] = $app->use('get_page', ['id' => $id])['revision'];
$text             = $app->use('change_page', $edit + ['title' => 'Live'])['refused'] ?? '';
check('nor change a published page', has($text, 'published') && column($id, 'title') === 'Renamed', $text);
$copy = $app->use('create_page', ['title' => 'Copy', 'copyOf' => $id]);
check('but copy it', $copy['status'] === 'unpublished' && column($copy['id'], 'content') === $before);
$publisher = new App($base, 'Publisher');
connect($publisher, $admin, 'pages:publish');
$answer = $publisher->use('change_page', $edit + ['title' => 'Live']);
check('an app that may publish can change it', column($id, 'title') === 'Live', json_encode($answer));
$publisher->use('set_page_status', ['id' => $copy['id'], 'status' => 'published']);
$html = (new Browser($address))->get("index.php?option=com_sfpagebuilder&view=page&id={$copy['id']}");
check('and publish others', has($html, 'Added by AI'));

echo "New elements\n";
$definition = "$directory/administrator/components/com_sfpagebuilder/packages/elements/definitions/notice.json";
copy(FIXTURES . '/addon/notice.json', $definition);
$list = $app->use('list_elements', ['types' => ['example/notice']]);
check('a new element is there at once', ($list['elements'][0]['settings']['tone']['default'] ?? '') === 'info');
$page = $app->use('create_page', ['title' => 'New element', 'elements' => [
    ['type' => 'section', 'children' => [['type' => 'example/notice', 'props' => ['title' => 'Closed today']]]],
]]);
check('and can be used on a page', isset($page['id']), json_encode($page));
$html = openEditor($admin, $page['id'] ?? 0);
check('the page with it opens in the visual editor', has($html, '"type":"example\/notice"') || has(
    $html,
    '"type":"example/notice"'
));
check('with its content', has(editorPage($html), 'Closed today'));
closePage($admin, $page['id'] ?? 0);
unlink($definition);
$answer = $app->use('get_page', ['id' => $page['id'] ?? 0]);
check('without the element, the page is kept', has(json_encode($answer), 'Closed today', 'add-on is missing'));

echo "Permissions\n";

if ((int) value("SELECT COUNT(*) FROM #__users WHERE username = 'manager'") === 0) {
    exec(sprintf(
        'php %s user:add --username=manager --name=Manager --password=%s --email=m@example.test --usergroup=Manager -n',
        escapeshellarg("$directory/cli/joomla.php"),
        escapeshellarg($password)
    ));
}

$manager = new Browser($address);
$manager->logIn('manager', $password);
$rules = ['core.manage' => [6 => 1], 'core.create' => [6 => 1], 'core.edit.own' => [6 => 1], 'core.edit' => [6 => 0],
    'core.edit.state' => [6 => 0], 'core.delete' => [6 => 0]];
setRules('com_sfpagebuilder', $rules);
$count = connections();
$theirs = new App($base, 'Theirs');
$keys   = connect($theirs, $manager, 'pages:publish');
check('connecting needs its own permission', connections() === $count && !isset($keys['access_token']));
check('and there is no link to it', !has($manager->get(LIST_VIEW), 'view=ai'));
$manager->get(AI_VIEW);
check('nor does the screen open', $manager->status === 403, (string) $manager->status);
setRules('com_sfpagebuilder', $rules + ['ai.connect' => [6 => 1]]);
connect($theirs, $manager, 'pages:publish');
check('a group with the permission can connect', connections() === $count + 1);
$text = $theirs->use('get_page', ['id' => $id])['refused'] ?? '';
check('the app cannot read what the user cannot edit', has($text, "no page with the id $id"), $text);
$text = $theirs->use('change_page', ['id' => $id, 'revision' => 'x', 'title' => 'Theirs'])['refused'] ?? '';
check('nor change it', $text !== '' && column($id, 'title') === 'Live', $text);
$own  = $theirs->use('create_page', ['title' => 'Own']);
$user = (int) value("SELECT id FROM #__users WHERE username = 'manager'");
check('it can create a page for the user', (int) column($own['id'] ?? 0, 'created_by') === $user, json_encode($own));
$text = $theirs->use('set_page_status', ['id' => $own['id'], 'status' => 'published'])['refused'] ?? '';
check('but not publish, because the user may not', has($text, 'may not publish')
    && (int) column($own['id'], 'published') === 0, $text);
$formatted = [['type' => 'section', 'children' => [
    ['type' => 'text', 'props' => ['content' => '<p>A <b>b</b></p>']],
]]];
$filter    = "UPDATE #__extensions SET params = JSON_SET(params, '$.filters.\"6\".filter_type', ?)"
    . " WHERE element = 'com_config'";
sql($filter, ['NH']);
clearCache();
$answer = $theirs->use('create_page', ['title' => 'Filtered', 'elements' => $formatted]);
check("Joomla's text filter for this user applies", has(json_encode($answer), '"A b"')
    || has(json_encode($answer), 'p>A b<'), json_encode($answer));
sql($filter, ['BL']);
clearCache();
$answer = $theirs->use('create_page', ['title' => 'Not filtered', 'elements' => $formatted]);
check('and only that', has(json_encode($answer), '<b>b<'), json_encode($answer));
setRules('com_sfpagebuilder', ['core.create' => [6 => 0]] + $rules + ['ai.connect' => [6 => 1]]);
$count = countPages();
$text  = $theirs->use('create_page', ['title' => 'Refused'])['refused'] ?? '';
check('nor create a page if the user may not', countPages() === $count && has($text, 'may not create'), $text);
$html = $manager->get(AI_VIEW);
check('users see only their own apps', has($html, 'Theirs') && !has($html, 'Publisher'));
preg_match('/name="([0-9a-f]{32})" value="1"/', $html, $token);
$foreign = (int) value("SELECT id FROM #__sfpagebuilder_connections WHERE name = 'Publisher'");
$count   = connections();
$manager->post(AI_VIEW, ['task' => 'ai.withdraw', 'id' => $foreign, $token[1] => 1]);
check('and cannot withdraw others', connections() === $count);
sql('UPDATE #__users SET block = 1 WHERE id = ?', [$user]);
$theirs->use('list_pages');
check('a blocked user has no AI access', $theirs->status === 403, (string) $theirs->status);
sql('UPDATE #__users SET block = 0 WHERE id = ?', [$user]);
setRules('com_sfpagebuilder', $rules);
$theirs->use('list_pages');
check('nor has one who has lost the permission', $theirs->status === 403, (string) $theirs->status);

echo "Keys\n";
$plain = new App($base);
$plain->send('POST', "$base/mcp", '{}', ['Authorization: Bearer ' . str_repeat('a', 43)]);
check('a made-up key is refused', $plain->status === 401
    && has($plain->headers['www-authenticate'], 'invalid_token'));
$app->ask('tools/list', [], ['Origin: https://evil.example']);
check('other websites are refused', $app->status === 403);
$answer = $app->send('GET', "$base/mcp");
check('without a key, there is no answer in any way', $app->status === 401);
$old = $app->refreshKey;
$new = $app->exchange(['grant_type' => 'refresh_token', 'refresh_token' => $old]);
check('keys can be renewed', ($new['refresh_token'] ?? $old) !== $old && isset($app->use('list_pages')['total']));
sql('UPDATE #__sfpagebuilder_keys SET used = used - 100 WHERE used IS NOT NULL');
$app->exchange(['grant_type' => 'refresh_token', 'refresh_token' => $old]);
$app->use('list_pages');
check('an old key that is used again ends the connection', $app->status === 401, (string) $app->status);
connect($app, $admin, 'pages:draft');
sql('UPDATE #__sfpagebuilder_keys SET expires = 1 WHERE kind = ?', ['access']);
$app->use('list_pages');
check('keys expire', $app->status === 401);
$app->exchange(['grant_type' => 'refresh_token', 'refresh_token' => $app->refreshKey]);
$app->use('list_pages');
check('and are then renewed', $app->status === 200);

echo "Withdrawing\n";
$html = $admin->get(AI_VIEW);
check('administrators see every app', has($html, 'Theirs', 'Publisher', 'Test &lt;b&gt;app&lt;/b&gt;'));
$mine = (int) value('SELECT MAX(id) FROM #__sfpagebuilder_connections');
$admin->post(AI_VIEW, ['task' => 'ai.withdraw', 'id' => $mine, str_repeat('0', 32) => 1]);
$app->use('list_pages');
check('withdrawing needs a valid form token', $app->status === 200);
preg_match('/name="([0-9a-f]{32})" value="1"/', $html, $token);
$html = $admin->post(AI_VIEW, ['task' => 'ai.withdraw', 'id' => $mine, $token[1] => 1]);
$app->use('list_pages');
check('an app without access is out at once', $app->status === 401 && has($html, 'has no access any more'));
$app->exchange(['grant_type' => 'refresh_token', 'refresh_token' => $app->refreshKey]);
check('and cannot come back', $app->status === 400);
$publisher->exchange(['grant_type' => 'refresh_token', 'refresh_token' => $publisher->refreshKey]);
$publisher->use('list_pages');
check('others still have access', $publisher->status === 200);
setAccess(0);
$publisher->use('list_pages');
check('switching AI access off stops all', $publisher->status === 403);

setRules('com_sfpagebuilder', []);

check('', true);
