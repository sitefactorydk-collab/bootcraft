<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Mcp;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Mcp\Access;
use Sitefactory\Bootcraft\Mcp\Http\Request;
use Sitefactory\Bootcraft\Mcp\OAuth\Addresses;
use Sitefactory\Bootcraft\Mcp\OAuth\AuthorizationServer;
use Sitefactory\Bootcraft\Mcp\OAuth\Client;
use Sitefactory\Bootcraft\Mcp\OAuth\Connection;
use Sitefactory\Bootcraft\Mcp\OAuth\PublicAddress;
use Sitefactory\Bootcraft\Mcp\OAuth\TrustedApps;
use Sitefactory\Bootcraft\Mcp\Refused;

final class AuthorizationServerTest extends TestCase
{
    private const BASE = 'https://example.com/api/index.php/v1/bootcraft';

    private const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    private const APP = 'https://claude.ai/oauth/app';

    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    private const SECRET = 'a-secret-of-this-test-only';

    private MemoryConnections $connections;

    private int $now = 1_800_000_000;

    private ?TrustedApps $apps = null;

    protected function setUp(): void
    {
        $this->connections = new MemoryConnections();
    }

    public function testAnAppFindsItsWayFromTheAddressAlone(): void
    {
        $challenge = $this->server()->challenge(new Request('POST'));
        self::assertSame(401, $challenge->status);
        self::assertSame(
            'Bearer resource_metadata="' . self::BASE . '/.well-known/oauth-protected-resource",'
                . ' scope="pages:read pages:draft"',
            $challenge->headers['WWW-Authenticate']
        );

        $resource = json_decode($this->server()->resourceMetadata('Test')->body, true);
        self::assertSame(self::BASE . '/mcp', $resource['resource']);
        self::assertSame([self::BASE], $resource['authorization_servers']);

        $server = json_decode($this->server()->serverMetadata()->body, true);
        self::assertSame(self::BASE, $server['issuer']);
        self::assertSame(['S256'], $server['code_challenge_methods_supported']);

        foreach (['authorization_endpoint', 'token_endpoint', 'registration_endpoint'] as $name) {
            self::assertStringStartsWith(self::BASE . '/oauth/', $server[$name]);
        }
    }

    public function testConnecting(): void
    {
        [$keys, $id] = $this->connect(Access::DRAFT);

        self::assertSame('Bearer', $keys['token_type']);
        self::assertSame('pages:read pages:draft', $keys['scope']);

        $connection = $this->authenticate($keys['access_token']);
        self::assertSame([42, Access::DRAFT], [$connection?->userId, $connection?->access]);

        foreach ([$keys['refresh_token'], $keys['access_token'] . 'x', '', $id] as $wrong) {
            self::assertNull($this->authenticate($wrong));
        }

        // Nothing that is stored can be used as a key.
        $stored = serialize($this->connections);

        foreach (['access_token', 'refresh_token'] as $name) {
            self::assertStringNotContainsString($keys[$name], $stored);
            self::assertNull($this->authenticate(hash('sha256', $keys[$name])));
        }

        $this->now += 3600;
        self::assertNull($this->authenticate($keys['access_token']));
    }

    public function testWithdrawing(): void
    {
        [$keys, $id] = $this->connect();
        $this->connections->remove(1);

        self::assertNull($this->authenticate($keys['access_token']));
        self::assertSame('invalid_grant', $this->refresh($keys, $id)['error']);
    }

    public function testRefreshing(): void
    {
        [$first, $id] = $this->connect();
        $second       = $this->refresh($first, $id);
        self::assertNotNull($this->authenticate($second['access_token']));

        // The app has lost the answer and asks again.
        $this->now += 30;
        self::assertArrayHasKey('access_token', $this->refresh($first, $id));

        // Much later, only a thief would use the old key. Nobody keeps access.
        $this->now += 100;
        self::assertSame('invalid_grant', $this->refresh($first, $id)['error']);
        self::assertNull($this->authenticate($second['access_token']));
        self::assertSame('invalid_grant', $this->refresh($second, $id)['error']);
    }

    public function testRefreshKeysExpireAndBelongToOneApp(): void
    {
        [$keys, $id] = $this->connect();
        $other       = $this->register(['https://other.example/callback'])['client_id'];
        self::assertSame('invalid_grant', $this->refresh($keys, $other)['error']);
        self::assertArrayHasKey('access_token', $this->refresh($keys, $id));

        [$keys, $id] = $this->connect();
        $this->now  += 30 * 86400;
        self::assertSame('invalid_grant', $this->refresh($keys, $id)['error']);
    }

    public function testACodeWorksOnceAndOnlyForTheAppThatAskedForIt(): void
    {
        [$code, $id] = $this->approve();
        $keys        = $this->exchange($code, $id);
        self::assertNotNull($this->authenticate($keys['access_token']));
        self::assertSame('invalid_grant', $this->exchange($code, $id)['error']);
        self::assertNull($this->authenticate($keys['access_token']), 'A stolen code must not leave access behind');

        $wrong = [
            ['code_verifier' => str_repeat('a', 43)], ['redirect_uri' => 'https://claude.ai/other'],
            ['code_verifier' => ''], ['client_id' => $this->register(['https://other.example/a'])['client_id']],
        ];

        foreach ($wrong as $change) {
            [$code, $id] = $this->approve();
            self::assertSame('invalid_grant', $this->exchange($code, $id, $change)['error']);
        }

        [$code, $id] = $this->approve();
        $this->now  += 60;
        self::assertSame('invalid_grant', $this->exchange($code, $id)['error']);
        [$code, $id] = $this->approve();
        self::assertSame('invalid_target', $this->exchange($code, $id, ['resource' => 'https://a.example'])['error']);
        self::assertSame('invalid_client', $this->exchange($code, 'made-up')['error']);
        self::assertSame('unsupported_grant_type', $this->exchange($code, $id, ['grant_type' => 'password'])['error']);
    }

    public function testTheAnswerForTheApp(): void
    {
        $request = $this->server()->readAuthorization($this->query());
        parse_str((string) parse_url($this->server()->approve($request, 42, Access::READ), PHP_URL_QUERY), $answer);
        self::assertSame(['a b&c', self::BASE], [$answer['state'], $answer['iss']]);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $answer['code']);
        self::assertSame('claude.ai', $request->host());

        $url = $this->server()->deny($request);
        self::assertStringStartsWith(self::CALLBACK . '?error=access_denied&', $url);
        self::assertStringNotContainsString('code', (string) parse_url($url, PHP_URL_QUERY));
    }

    public function testBadRequestsNeverReachTheQuestion(): void
    {
        $id    = $this->register([self::CALLBACK])['client_id'];
        $wrong = [
            ['client_id' => 'made-up'], ['client_id' => substr($id, 0, -2) . 'xx'],
            ['redirect_uri' => 'https://evil.example/'],
            ['redirect_uri' => self::CALLBACK . '/more'], ['response_type' => 'token'], ['code_challenge' => ''],
            ['code_challenge_method' => 'plain'], ['resource' => 'https://other.example/mcp'],
            ['state' => str_repeat('a', 2001)], ['client_id' => ['a']],
        ];

        foreach ($wrong as $change) {
            try {
                $this->server()->readAuthorization($change + $this->query());
                self::fail((string) json_encode($change));
            } catch (Refused $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }

        $this->expectException(Refused::class);
        $this->server()->approve($this->server()->readAuthorization($this->query()), 42, 'everything');
    }

    public function testOnlySafeAddressesCanRegister(): void
    {
        $wrong = [
            null, [], 'https://a.example', ['http://a.example/'], ['javascript:alert(1)'],
            ['https://a.example@evil.example/'],
            ["https://a.example/\n"], ['https://a.example\\@evil.example/'], ['http://localhost.evil.example/'], [1],
            ['data:text/html,x'], ['//a.example'], ['https://exämple.com/'], array_fill(0, 11, 'https://a.example/'),
            ['https://a.example/' . str_repeat('a', 2000)],
        ];

        foreach ($wrong as $uris) {
            self::assertSame('invalid_redirect_uri', $this->register($uris)['error'], (string) json_encode($uris));
        }

        $tooLong = $this->register(['https://a.example'], str_repeat(' ', 20_000));
        self::assertSame('invalid_redirect_uri', $tooLong['error']);
        self::assertSame([], $this->connections->connections);
        self::assertSame('none', $this->register(['https://a.example'])['token_endpoint_auth_method']);
    }

    public function testProgramsOnTheUsersComputerMayChangeTheirPort(): void
    {
        $uris   = ['http://localhost/callback', 'http://127.0.0.1:80/callback'];
        $client = Client::register('Local', $uris, self::SECRET);

        foreach (['http://localhost:3118/callback', 'http://127.0.0.1:5000/callback'] as $uri) {
            self::assertTrue($client->mayRedirectTo($uri), $uri);
        }

        foreach (
            [
                'http://localhost:3118/other', 'https://localhost:3118/callback',
                'http://localhost.evil.example/callback',
                'http://localhost:3118@evil.example/callback', 'http://[::1]:3118/callback',
            ] as $uri
        ) {
            self::assertFalse($client->mayRedirectTo($uri), $uri);
        }

        self::assertFalse(Client::register('Web', ['https://a.example:1/b'], self::SECRET)
            ->mayRedirectTo('https://a.example:2/b'));
    }

    public function testNamesCannotHideAnything(): void
    {
        $name = $this->register([self::CALLBACK], "Cl\u{202E}aude\u{200B}\n\n " . str_repeat('x', 200))['client_name'];

        self::assertStringStartsWith('Cl aude x', $name);
        self::assertSame(80, preg_match_all('/./u', $name));
    }

    public function testMakingElementsIsAnAddition(): void
    {
        [$keys] = $this->connect(Access::DRAFT . ' ' . Access::ELEMENTS);
        self::assertSame('pages:read pages:draft elements:draft', $keys['scope']);

        foreach (['', Access::ELEMENTS, Access::DRAFT . ' ', Access::DRAFT . ' pages:publish', 'all'] as $wrong) {
            try {
                $this->approve($wrong);
                self::fail("\"$wrong\" was accepted");
            } catch (Refused $e) {
                self::assertStringContainsString('Choose what', $e->getMessage());
            }
        }

        self::assertFalse(Access::allows(Access::PUBLISH, Access::ELEMENTS));
        self::assertFalse(Access::allows(Access::DRAFT . ' ' . Access::ELEMENTS, Access::PUBLISH));
    }

    public function testRawHtmlIsAnAdditionToo(): void
    {
        [$keys] = $this->connect(Access::DRAFT . ' ' . Access::HTML);
        self::assertSame('pages:read pages:draft pages:html', $keys['scope']);
        [$keys] = $this->connect(Access::PUBLISH . ' ' . Access::ELEMENTS . ' ' . Access::HTML);
        self::assertSame('pages:read pages:draft pages:publish elements:draft pages:html', $keys['scope']);

        foreach (['', Access::DRAFT . ' ' . Access::HTML . ' ', Access::HTML . ' ' . Access::DRAFT] as $wrong) {
            self::assertFalse(Access::isValid($wrong), $wrong);
        }

        self::assertFalse(Access::isValid(Access::DRAFT . ' ' . Access::HTML . ' ' . Access::HTML));
        self::assertFalse(Access::allows(Access::PUBLISH, Access::HTML));
        self::assertFalse(Access::allows(Access::PUBLISH . ' ' . Access::ELEMENTS, Access::HTML));
        self::assertFalse(Access::allows(Access::DRAFT . ' ' . Access::HTML, Access::PUBLISH));
        self::assertFalse(Access::allows(Access::DRAFT . ' ' . Access::HTML, Access::ELEMENTS));
    }

    public function testAnAppCanPublishItsDescriptionInsteadOfRegistering(): void
    {
        $metadata = fn (): array => json_decode($this->server()->serverMetadata()->body, true);
        self::assertFalse($metadata()['client_id_metadata_document_supported']);

        $documents  = new MemoryDocuments([self::APP => self::description()]);
        $this->apps = new TrustedApps($documents, []);
        self::assertFalse($metadata()['client_id_metadata_document_supported']);
        $this->apps = new TrustedApps($documents, ['claude.ai']);
        self::assertTrue($metadata()['client_id_metadata_document_supported']);
        self::assertSame(['none'], $metadata()['token_endpoint_auth_methods_supported']);
        self::assertStringEndsWith('/oauth/register', $metadata()['registration_endpoint']);

        $query   = ['client_id' => self::APP] + $this->query();
        $request = $this->server()->readAuthorization($query);
        self::assertSame(['Claude', 'claude.ai'], [$request->client->name, $request->client->domain]);
        self::assertSame([self::APP], $documents->loaded);
        parse_str((string) parse_url($this->server()->approve($request, 42, Access::DRAFT), PHP_URL_QUERY), $answer);

        // Strangers can ask for keys, so nothing is loaded there.
        $other = 'https://claude.ai/oauth/other';
        self::assertSame('invalid_grant', $this->exchange($answer['code'], $other)['error']);
        $keys = $this->exchange($answer['code'], self::APP);
        self::assertSame(42, $this->authenticate($keys['access_token'])?->userId);
        self::assertSame('invalid_grant', $this->refresh($keys, $other)['error']);
        $keys = $this->refresh($keys, self::APP);
        self::assertNotNull($this->authenticate($keys['access_token']));
        self::assertSame([self::APP], $documents->loaded);

        // A domain that is taken off the list gets no new keys.
        $this->apps = new TrustedApps($documents, ['vscode.dev']);
        self::assertSame('invalid_client', $this->refresh($keys, self::APP)['error']);
        $this->apps = null;
        self::assertSame('invalid_client', $this->refresh($keys, self::APP)['error']);
    }

    public function testAppsThatHaveRegisteredStillWorkNextToIt(): void
    {
        $this->apps = new TrustedApps(new MemoryDocuments([]), TrustedApps::DOMAINS);
        [$keys, $id] = $this->connect();
        self::assertArrayHasKey('access_token', $this->refresh($keys, $id));
        self::assertNull($this->server()->readAuthorization($this->query())->client->domain);
    }

    public function testOnlyAddressesOnTheListAreLoaded(): void
    {
        $documents  = new MemoryDocuments([]);
        $this->apps = new TrustedApps($documents, ['claude.ai']);
        $wrong      = [
            'http://claude.ai/app', 'HTTPS://claude.ai/app', 'https://evil.example/app', 'https://www.claude.ai/app',
            'https://claude.ai.evil.example/app', 'https://claude.ai@evil.example/app', 'https://claude.ai:8080/app',
            'https://claude.ai', 'https://claude.ai/', 'https://claude.ai/app?next=https://evil.example',
            'https://claude.ai/app#a', 'https://claude.ai/../app', 'https://claude.ai/a/./b', 'https://claude.ai/a/..',
            'https://claude.ai/%2e%2e/app', "https://claude.ai/app\n", 'https://claude.ai\\@evil.example/app',
            'https://127.0.0.1/app', 'https://[::1]/app', 'https://claude.ai//app',
            'https://claude.ai/' . str_repeat('a', 500),
        ];

        foreach ($wrong as $id) {
            try {
                $this->server()->readAuthorization(['client_id' => $id] + $this->query());
                self::fail($id);
            } catch (Refused $e) {
                self::assertMatchesRegularExpression('/not allowed|does not accept/', $e->getMessage(), $id);
            }
        }

        self::assertSame([], $documents->loaded);
    }

    /**
     * @dataProvider badDescriptions
     */
    public function testBadDescriptionsAreRefused(string $json, string $reason): void
    {
        $this->apps = new TrustedApps(new MemoryDocuments([self::APP => $json]), ['claude.ai']);
        $this->expectException(Refused::class);
        $this->expectExceptionMessageMatches("/$reason/");
        $this->server()->readAuthorization(['client_id' => self::APP] + $this->query());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function badDescriptions(): array
    {
        return [
            'no JSON'             => ['<html>', 'no valid description'],
            'no object'           => ['"a"', 'no valid description'],
            'of another app'      => [
                self::description(['client_id' => 'https://claude.ai/oauth/other']), 'no valid description',
            ],
            'without an id'       => [self::description(['client_id' => null]), 'no valid description'],
            'with a secret'       => [self::description(['client_secret' => 'a']), 'holds a secret'],
            'needs a signature'   => [
                self::description(['token_endpoint_auth_method' => 'private_key_jwt']), 'not supported',
            ],
            'needs one of two'    => [
                self::description(['token_endpoint_auth_methods_supported' => ['private_key_jwt', 'tls_client_auth']]),
                'not supported',
            ],
            'no answers'          => [self::description(['redirect_uris' => []]), 'names no address'],
            'answers not a list'  => [self::description(['redirect_uris' => self::CALLBACK]), 'names no address'],
            'unsafe answers only' => [
                self::description(['redirect_uris' => ['http://claude.ai/a', 'app://callback', 1]]), 'names no address',
            ],
            'another answer'      => [
                self::description(['redirect_uris' => ['https://claude.ai/other']]), 'has not registered',
            ],
        ];
    }

    public function testWhatRealDescriptionsHold(): void
    {
        $read = static fn (array $change): Client => Client::fromDocument(self::APP, self::description($change));

        // ChatGPT names both ways to sign in, and its own first.
        self::assertSame('Claude', $read([
            'token_endpoint_auth_method'            => 'private_key_jwt',
            'token_endpoint_auth_methods_supported' => ['private_key_jwt', 'none'],
        ])->name);
        // Visual Studio Code: a program with a fixed port, and a website.
        $client = $read(['redirect_uris' => ['http://127.0.0.1:33418/', 'https://vscode.dev/redirect']]);
        self::assertTrue($client->mayRedirectTo('http://127.0.0.1:50000/'));
        self::assertTrue($client->mayRedirectTo('https://vscode.dev/redirect'));
        self::assertFalse($client->mayRedirectTo('http://127.0.0.1:50000/other'));
        // Addresses for other purposes do no harm, and cannot be used.
        $client = $read(['redirect_uris' => ['app://callback', self::CALLBACK]]);
        self::assertFalse($client->mayRedirectTo('app://callback'));
        self::assertSame('Cl aude', $read(['client_name' => "Cl\u{202E}aude\u{200B}"])->name);
        self::assertSame('', $read(['client_name' => ['a']])->name);
    }

    public function testTheListOfDomains(): void
    {
        self::assertSame(
            ['claude.ai', 'a-b.example.com', 'xn--exmple-cua.com'],
            TrustedApps::readDomains(" Claude.ai,a-b.example.com;\nhttps://claude.ai/oauth  xn--exmple-cua.com")
        );
        self::assertSame([], TrustedApps::readDomains(
            'localhost 127.0.0.1 [::1] 10.1 *.example.com .com a..com -a.com exämple.com claude.ai:443 @a.com a.com.'
        ));
        self::assertSame(TrustedApps::DOMAINS, TrustedApps::readDomains(implode(', ', TrustedApps::DOMAINS)));
    }

    public function testAddressesInsideNetworksAreNotPublic(): void
    {
        foreach (
            [
                '127.0.0.1', '10.0.0.1', '172.16.0.1', '192.168.1.1', '169.254.169.254', '0.0.0.0', '100.64.0.1',
                '100.127.255.255', '192.0.0.1', '198.19.0.1', '203.0.113.5', '224.0.0.1', '255.255.255.255', '::1',
                '::',
                '::ffff:127.0.0.1', '::ffff:8.8.8.8', '64:ff9b::7f00:1', 'fe80::1', 'fc00::1', 'fd12::1', 'ff02::1',
                '2002:7f00:1::', '2001:0:1::', '2001:db8::1', 'claude.ai', '', '2130706433', '0x7f.1',
            ] as $ip
        ) {
            self::assertFalse(PublicAddress::is($ip), $ip);
        }

        foreach (
            [
                '8.8.8.8', '100.63.255.255', '100.128.0.1', '160.79.104.10', '172.32.0.1', '223.255.255.1',
                '2607:6bc0::10', '2a00:1450:4001::200e', '2001:4860:4860::8888',
            ] as $ip
        ) {
            self::assertTrue(PublicAddress::is($ip), $ip);
        }
    }

    /**
     * @param array<string, mixed> $change
     */
    private static function description(array $change = []): string
    {
        return (string) json_encode($change + [
            'client_id'                  => self::APP,
            'client_name'                => 'Claude',
            'redirect_uris'              => [self::CALLBACK],
            'grant_types'                => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_method' => 'none',
        ]);
    }

    /**
     * @return array{array<string, mixed>, string} The keys, and the id of the app.
     */
    private function connect(string $access = Access::DRAFT): array
    {
        [$code, $id] = $this->approve($access);

        return [$this->exchange($code, $id), $id];
    }

    /**
     * @return array{string, string} The code, and the id of the app.
     */
    private function approve(string $access = Access::DRAFT): array
    {
        $query = $this->query();
        $url   = $this->server()->approve($this->server()->readAuthorization($query), 42, $access);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $answer);

        return [$answer['code'], $query['client_id']];
    }

    /**
     * @return array<string, string>
     */
    private function query(): array
    {
        return [
            'response_type'         => 'code',
            'client_id'             => $this->register([self::CALLBACK])['client_id'],
            'redirect_uri'          => self::CALLBACK,
            'code_challenge'        => Client::encode(hash('sha256', self::VERIFIER, true)),
            'code_challenge_method' => 'S256',
            'resource'              => self::BASE . '/mcp',
            'state'                 => 'a b&c',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function register(mixed $uris, string $name = 'Claude'): array
    {
        $body = (string) json_encode(['client_name' => $name, 'redirect_uris' => $uris]);

        return json_decode($this->server()->register(new Request('POST', [], $body))->body, true);
    }

    /**
     * @param array<string, string> $change
     *
     * @return array<string, mixed>
     */
    private function exchange(string $code, string $id, array $change = []): array
    {
        return json_decode($this->server()->token($change + [
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'client_id'     => $id,
            'redirect_uri'  => self::CALLBACK,
            'code_verifier' => self::VERIFIER,
            'resource'      => self::BASE . '/mcp',
        ])->body, true);
    }

    /**
     * @param array<string, mixed> $keys
     *
     * @return array<string, mixed>
     */
    private function refresh(array $keys, string $id): array
    {
        return json_decode($this->server()->token([
            'grant_type' => 'refresh_token', 'refresh_token' => $keys['refresh_token'], 'client_id' => $id,
        ])->body, true);
    }

    private function authenticate(string $key): ?Connection
    {
        return $this->server()->authenticate(new Request('POST', ['Authorization' => "Bearer $key"]));
    }

    private function server(): AuthorizationServer
    {
        $addresses = new Addresses(self::BASE);

        return new AuthorizationServer($addresses, $this->connections, self::SECRET, $this->now, $this->apps);
    }
}
