<?php

/**
 * An AI app for the tests on a real Joomla site. Needs site.php.
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

const CALLBACK = 'http://localhost:9999/callback';
const AI_VIEW = 'administrator/index.php?option=com_bootcraft&view=ai';
const API = 'api/index.php/v1/bootcraft';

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

    /**
     * @param string $document Where the app describes itself. Without it, the app registers.
     */
    public function __construct(
        private readonly string $address,
        private readonly string $name = 'Test <b>app</b>',
        private readonly string $document = ''
    ) {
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

        $this->clientId = $this->document !== '' ? $this->document : $this->send(
            'POST',
            $this->server['registration_endpoint'],
            (string) json_encode(['client_name' => $this->name, 'redirect_uris' => ['http://localhost/callback']])
        )['client_id'];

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
function connect(App $app, Browser $browser, string $access, bool $makesElements = false): array
{
    global $address;

    $html = $browser->get(substr($app->start(), strlen($address) + 1));
    $url  = $browser->locationOf(AI_VIEW, question($html) + ['task' => 'ai.allow', 'access' => $access]
        + ($makesElements ? ['elements' => 1] : []));

    return str_starts_with($url, CALLBACK) ? $app->finish($url) : ['error' => $url];
}

function setAccess(int $value): void
{
    sql(
        "UPDATE #__extensions SET params = JSON_SET(params, '$.ai_access', ?) WHERE element = 'com_bootcraft'"
            . " AND type = 'component'",
        [$value]
    );
    clearCache();
}
