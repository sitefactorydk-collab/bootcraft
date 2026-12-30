<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Mcp;

use JsonException;
use Sitefactory\SFPageBuilder\Mcp\Http\Request;
use Sitefactory\SFPageBuilder\Mcp\Http\Response;
use stdClass;

/**
 * Speaks the Model Context Protocol over HTTP, for a user who is signed in already.
 *
 * Since 2026-07-28, every request stands on its own. Older versions start with a handshake. Our tools are the same in
 * both, and we never needed a session, so both work side by side.
 */
final class Server
{
    private const CURRENT = ['2026-07-28'];

    private const OLDER = ['2025-11-25', '2025-06-18'];

    private const META = 'io.modelcontextprotocol/';

    private const MAX_BYTES = 6_000_000;

    private const MAX_DEPTH = 100;

    public function __construct(
        private readonly Tools $tools,
        private readonly string $name,
        private readonly string $version
    ) {
    }

    public function handle(Request $request): Response
    {
        if ($request->method !== 'POST') {
            return new Response(405, '', ['Allow' => 'POST']);
        }

        if (strlen($request->body) > self::MAX_BYTES) {
            return self::error(413, null, -32600, 'The request is too large');
        }

        try {
            $message = json_decode($request->body, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::error(400, null, -32700, 'Not valid JSON');
        }

        if (
            !$message instanceof stdClass
            || ($message->jsonrpc ?? null) !== '2.0'
            || !is_string($message->method ?? null)
            || !(($message->params ?? new stdClass()) instanceof stdClass)
        ) {
            return self::error(400, null, -32600, 'Not a single JSON-RPC request');
        }

        if (!property_exists($message, 'id')) {
            return new Response(202);
        }

        if (!is_string($message->id) && !is_int($message->id)) {
            return self::error(400, null, -32600, 'The id must be a text or a whole number');
        }

        $params = $message->params ?? new stdClass();
        $meta   = ($params->_meta ?? null) instanceof stdClass ? $params->_meta : new stdClass();
        $header = $request->header('mcp-protocol-version');
        $asked  = $meta->{self::META . 'protocolVersion'} ?? null;

        if ($asked === null && ($header === null || in_array($header, self::OLDER, true))) {
            return $this->answerOlder($message->id, $message->method, $params);
        }

        return $this->checkCurrent($request, $message, $params, $meta, $header, $asked)
            ?? $this->answerCurrent($message->id, $message->method, $params);
    }

    /**
     * What the headers and the metadata of a request must be since 2026-07-28.
     */
    private function checkCurrent(
        Request $request,
        stdClass $message,
        stdClass $params,
        stdClass $meta,
        ?string $header,
        mixed $asked
    ): ?Response {
        if ($header === null || $header !== $asked) {
            return self::error(
                400,
                $message->id,
                -32020,
                'Header mismatch: MCP-Protocol-Version must be the same as in _meta'
            );
        }

        if (!in_array($asked, self::CURRENT, true)) {
            return self::error(400, $message->id, -32022, 'Unsupported protocol version', [
                'supported' => [...self::CURRENT, ...self::OLDER],
                'requested' => $asked,
            ]);
        }

        if ($request->header('mcp-method') !== $message->method) {
            return self::error(400, $message->id, -32020, 'Header mismatch: Mcp-Method must be the same as "method"');
        }

        if (
            $message->method === 'tools/call'
            && self::decode((string) $request->header('mcp-name')) !== ($params->name ?? null)
        ) {
            return self::error(400, $message->id, -32020, 'Header mismatch: Mcp-Name must be the name of the tool');
        }

        if (!($meta->{self::META . 'clientCapabilities'} ?? null) instanceof stdClass) {
            return self::error(400, $message->id, -32602, '_meta needs ' . self::META . 'clientCapabilities');
        }

        return null;
    }

    private function answerCurrent(string|int $id, string $method, stdClass $params): Response
    {
        $cache  = ['ttlMs' => 60_000, 'cacheScope' => 'private'];
        $common = [
            'resultType' => 'complete',
            '_meta'      => [self::META . 'serverInfo' => $this->info()],
        ];

        return match ($method) {
            'server/discover' => self::result($id, $common + $cache + [
                'supportedVersions' => [...self::CURRENT, ...self::OLDER],
                'capabilities'      => ['tools' => new stdClass()],
                'instructions'      => $this->tools->instructions(),
            ]),
            'tools/list'      => self::result($id, $common + $cache + ['tools' => $this->tools->all()]),
            'tools/call'      => $this->call($id, $params, $common),
            default           => self::error(404, $id, -32601, "There is no method $method"),
        };
    }

    private function answerOlder(string|int $id, string $method, stdClass $params): Response
    {
        $asked = $params->protocolVersion ?? null;

        return match ($method) {
            'initialize' => self::result($id, [
                'protocolVersion' => in_array($asked, self::OLDER, true) ? $asked : self::OLDER[0],
                'capabilities'    => ['tools' => new stdClass()],
                'serverInfo'      => $this->info(),
                'instructions'    => $this->tools->instructions(),
            ]),
            'ping'       => self::result($id, new stdClass()),
            'tools/list' => self::result($id, ['tools' => $this->tools->all()]),
            'tools/call' => $this->call($id, $params, []),
            default      => self::error(200, $id, -32601, "There is no method $method"),
        };
    }

    /**
     * A mistake that the assistant can correct is a result with "isError". It would not see a protocol error.
     *
     * @param array<string, mixed> $common
     */
    private function call(string|int $id, stdClass $params, array $common): Response
    {
        $name      = $params->name ?? null;
        $arguments = $params->arguments ?? new stdClass();

        if (!is_string($name) || !$this->tools->has($name)) {
            return self::error(200, $id, -32602, 'There is no such tool');
        }

        // Some languages write an empty object as an empty list.
        $arguments = $arguments === [] ? new stdClass() : $arguments;

        try {
            if (!$arguments instanceof stdClass) {
                throw new Refused('The arguments must be an object.');
            }

            $text    = self::encode($this->tools->call($name, $arguments));
            $isError = false;
        } catch (Refused $e) {
            $text    = $e->getMessage();
            $isError = true;
        }

        return self::result($id, $common + [
            'content' => [['type' => 'text', 'text' => $text]],
            'isError' => $isError,
        ]);
    }

    /**
     * @return array{name: string, title: string, version: string}
     */
    private function info(): array
    {
        return ['name' => 'sf-page-builder', 'title' => $this->name, 'version' => $this->version];
    }

    /**
     * Header values with unusual characters are sent in Base64.
     */
    private static function decode(string $value): string
    {
        return preg_match('/^=\?base64\?(.*)\?=$/D', $value, $match)
            ? (string) base64_decode($match[1], true)
            : $value;
    }

    private static function encode(mixed $data): string
    {
        return json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    private static function result(string|int $id, mixed $result): Response
    {
        return Response::json(200, ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function error(
        int $status,
        string|int|null $id,
        int $code,
        string $message,
        ?array $data = null
    ): Response {
        return Response::json($status, ['jsonrpc' => '2.0', 'id' => $id, 'error' => [
            'code' => $code, 'message' => $message,
        ] + ($data === null ? [] : ['data' => $data])]);
    }
}
