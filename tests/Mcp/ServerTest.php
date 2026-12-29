<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Mcp;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Mcp\Access;
use Sitefactory\SFPageBuilder\Mcp\Http\Request;
use Sitefactory\SFPageBuilder\Mcp\Server;
use Sitefactory\SFPageBuilder\Mcp\Tools;
use stdClass;

/**
 * The protocol, as https://modelcontextprotocol.io/specification describes it.
 */
final class ServerTest extends TestCase
{
    private const VERSION = 'io.modelcontextprotocol/protocolVersion';

    private const CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';

    public function testCurrentVersion(): void
    {
        [$status, $answer] = $this->current('server/discover');
        self::assertSame(200, $status);
        self::assertSame('2026-07-28', $answer['result']['supportedVersions'][0]);
        self::assertSame('complete', $answer['result']['resultType']);
        self::assertSame('Test', $answer['result']['_meta']['io.modelcontextprotocol/serverInfo']['title']);

        [, $answer] = $this->current('tools/list');
        self::assertSame('private', $answer['result']['cacheScope']);
        self::assertSame('list_elements', $answer['result']['tools'][0]['name']);

        [$status, $answer] = $this->current('tools/call', ['name' => 'list_elements'], ['mcp-name' => 'list_elements']);
        self::assertSame([200, false], [$status, $answer['result']['isError']]);
        self::assertSame(['section'], json_decode($answer['result']['content'][0]['text'], true)['topLevel']);

        [$status] = $this->current('tools/call', ['name' => 'list_elements'], [
            'mcp-name' => '=?base64?' . base64_encode('list_elements') . '?=',
        ]);
        self::assertSame(200, $status);

        [$status, $answer] = $this->current('resources/list');
        self::assertSame([404, -32601], [$status, $answer['error']['code']]);
    }

    public function testCurrentVersionNeedsMatchingHeaders(): void
    {
        $wrong = [
            [['mcp-method' => 'tools/call'], -32020],
            [['mcp-protocol-version' => '2025-11-25'], -32020],
            [['mcp-protocol-version' => ''], -32020],
        ];

        foreach ($wrong as [$headers, $code]) {
            [$status, $answer] = $this->current('tools/list', [], $headers);
            self::assertSame([400, $code], [$status, $answer['error']['code']]);
        }

        [$status, $answer] = $this->current('tools/call', ['name' => 'get_page'], ['mcp-name' => 'list_pages']);
        self::assertSame([400, -32020], [$status, $answer['error']['code']]);

        [$status, $answer] = $this->current('tools/list', ['_meta' => [self::VERSION => '2026-07-28']]);
        self::assertSame([400, -32602], [$status, $answer['error']['code']]);

        [$status, $answer] = $this->current('tools/list', ['_meta' => [self::VERSION => '1900-01-01']], [
            'mcp-protocol-version' => '1900-01-01',
        ]);
        self::assertSame([400, -32022], [$status, $answer['error']['code']]);
        self::assertSame(['2026-07-28', '2025-11-25', '2025-06-18'], $answer['error']['data']['supported']);
        self::assertSame('1900-01-01', $answer['error']['data']['requested']);
    }

    public function testOlderVersions(): void
    {
        $versions = ['2025-06-18' => '2025-06-18', '2025-11-25' => '2025-11-25', '2024-11-05' => '2025-11-25'];

        foreach ($versions as $a => $b) {
            [$status, $answer] = $this->send(['id' => 1, 'method' => 'initialize', 'params' => [
                'protocolVersion' => $a, 'capabilities' => new stdClass(),
            ]]);
            self::assertSame([200, $b], [$status, $answer['result']['protocolVersion']]);
        }

        [$status, $answer] = $this->send(['method' => 'notifications/initialized']);
        self::assertSame([202, null], [$status, $answer]);

        $older = ['mcp-protocol-version' => '2025-11-25'];
        [, $answer] = $this->send(['id' => 'a', 'method' => 'tools/list'], $older);
        self::assertSame('a', $answer['id']);
        self::assertSame(['tools'], array_keys($answer['result']));

        [, $answer] = $this->send(['id' => 2, 'method' => 'tools/call', 'params' => [
            'name' => 'get_page', 'arguments' => ['id' => 5],
        ]], $older);
        self::assertTrue($answer['result']['isError']);

        [, $answer] = $this->send(['id' => 2, 'method' => 'tools/call', 'params' => [
            'name' => 'list_pages', 'arguments' => [],
        ]], $older);
        self::assertFalse($answer['result']['isError']);

        [, $answer] = $this->send(['id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'delete_page']], $older);
        self::assertSame(-32602, $answer['error']['code']);

        [$status, $answer] = $this->send(['id' => 4, 'method' => 'ping'], $older);
        self::assertSame([200, []], [$status, $answer['result']]);
    }

    public function testNonsense(): void
    {
        self::assertSame(405, $this->server()->handle(new Request('GET'))->status);

        $bodies = ['', '{', '[]', '[{"jsonrpc":"2.0","id":1,"method":"ping"}]', '{"id":1,"method":"ping"}', '1'];

        foreach ($bodies as $body) {
            self::assertSame(400, $this->server()->handle(new Request('POST', [], $body))->status, $body);
        }

        foreach ([['id' => null], ['id' => 1.5], ['id' => 1, 'params' => [1]], ['id' => 1, 'method' => 7]] as $wrong) {
            self::assertSame(400, $this->send($wrong + ['method' => 'ping'])[0]);
        }

        self::assertSame(413, $this->server()->handle(new Request('POST', [], str_repeat(' ', 6_000_001)))->status);
    }

    /**
     * @param array<string, mixed>  $params
     * @param array<string, string> $headers
     *
     * @return array{int, mixed}
     */
    private function current(string $method, array $params = [], array $headers = []): array
    {
        return $this->send(
            ['id' => 1, 'method' => $method, 'params' => $params + ['_meta' => [
                self::VERSION => '2026-07-28', self::CAPABILITIES => new stdClass(),
            ]]],
            $headers + ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => $method]
        );
    }

    /**
     * @param array<string, mixed>  $message
     * @param array<string, string> $headers
     *
     * @return array{int, mixed}
     */
    private function send(array $message, array $headers = []): array
    {
        $headers  = array_change_key_case(array_reverse($headers, true));
        $body     = json_encode(['jsonrpc' => '2.0'] + $message, JSON_THROW_ON_ERROR);
        $response = $this->server()->handle(new Request('POST', $headers, $body));

        return [$response->status, $response->body === '' ? null : json_decode($response->body, true)];
    }

    private function server(): Server
    {
        $registry = Registry::builtIn();

        return new Server(new Tools($registry, new MemoryPages($registry), Access::DRAFT), 'Test', '1.2.3');
    }
}
