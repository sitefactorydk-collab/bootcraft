<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Mcp\OAuth;

use Sitefactory\Bootcraft\Mcp\Access;
use Sitefactory\Bootcraft\Mcp\Http\Request;
use Sitefactory\Bootcraft\Mcp\Http\Response;
use Sitefactory\Bootcraft\Mcp\Refused;

/**
 * Lets a user connect an AI app without copying any key: OAuth 2.1, as the Model Context Protocol describes it.
 *
 * The app sends the user to the website. The user logs in there as always and agrees. The app gets a code through the
 * browser and exchanges it for keys. It never sees the password.
 */
final class AuthorizationServer
{
    private const CODE_LIFETIME = 60;

    private const ACCESS_LIFETIME = 3600;

    /** After this long without use, the user has to connect again. */
    private const REFRESH_LIFETIME = 30 * 86400;

    /** An app can lose an answer, or ask twice at the same moment. Later use of an old key means it was stolen. */
    private const REFRESH_GRACE = 60;

    private const MAX_STATE = 2000;

    private const MAX_REGISTRATION = 20_000;

    /**
     * @param string           $secret A long random text that only this website knows.
     * @param TrustedApps|null $apps   Without it, apps can only connect after they have registered.
     */
    public function __construct(
        private readonly Addresses $addresses,
        private readonly Connections $connections,
        private readonly string $secret,
        private readonly int $now,
        private readonly ?TrustedApps $apps = null
    ) {
        if (strlen($secret) < 16) {
            throw new Refused('The website has no secret key, so AI apps cannot connect.');
        }
    }

    public function resourceMetadata(string $name): Response
    {
        return Response::json(200, [
            'resource'                 => $this->addresses->server(),
            'resource_name'            => $name,
            'authorization_servers'    => [$this->addresses->base],
            'scopes_supported'         => Access::SCOPES,
            'bearer_methods_supported' => ['header'],
        ]);
    }

    public function serverMetadata(): Response
    {
        return Response::json(200, [
            'issuer'                                         => $this->addresses->base,
            'authorization_endpoint'                         => $this->addresses->authorize(),
            'token_endpoint'                                 => $this->addresses->token(),
            'registration_endpoint'                          => $this->addresses->register(),
            'scopes_supported'                               => Access::SCOPES,
            'response_types_supported'                       => ['code'],
            'response_modes_supported'                       => ['query'],
            'grant_types_supported'                          => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported'          => ['none'],
            'code_challenge_methods_supported'               => ['S256'],
            'authorization_response_iss_parameter_supported' => true,
            // Apps that know this way then use it, and no longer register. Registering stays for all others.
            'client_id_metadata_document_supported'          => $this->apps?->areAccepted() ?? false,
            // We issue no identity tokens. Apps find this document where OpenID Connect expects it, and many then
            // insist on these three.
            'jwks_uri'                                       => $this->addresses->keys(),
            'subject_types_supported'                        => ['public'],
            'id_token_signing_alg_values_supported'          => ['RS256'],
        ]);
    }

    public function register(Request $request): Response
    {
        // Anyone can send this, so a large text is not even read.
        $data = strlen($request->body) > self::MAX_REGISTRATION ? null : json_decode($request->body, true, 16);

        try {
            $client = Client::register($data['client_name'] ?? '', $data['redirect_uris'] ?? null, $this->secret);
        } catch (Refused $e) {
            return self::error(400, 'invalid_redirect_uri', $e->getMessage());
        }

        return Response::json(201, [
            'client_id'                  => $client->id,
            'client_id_issued_at'        => $this->now,
            'client_name'                => $client->name,
            'redirect_uris'              => $client->redirectUris,
            'grant_types'                => ['authorization_code', 'refresh_token'],
            'response_types'             => ['code'],
            'token_endpoint_auth_method' => 'none',
        ]);
    }

    /**
     * Checks what an app asks for. A mistake is shown to the user and never sent to an address, because everything
     * here can come from a stranger.
     *
     * This can load the description of the app, so call it only for a user who may connect apps.
     *
     * @param array<string, mixed> $query
     *
     * @throws Refused
     */
    public function readAuthorization(array $query): Authorization
    {
        $query  = array_filter($query, 'is_string');
        $client = $this->findClient($query['client_id'] ?? '');
        $target = $query['redirect_uri'] ?? '';

        if (!$client->mayRedirectTo($target)) {
            throw new Refused('The app wants the answer at an address that it has not registered.');
        }

        if (($query['response_type'] ?? '') !== 'code') {
            throw new Refused('The app asks for an answer that is not supported (response_type).');
        }

        if (
            ($query['code_challenge_method'] ?? '') !== 'S256'
            || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $query['code_challenge'] ?? '')
        ) {
            throw new Refused('The app does not protect the connection as required (PKCE with S256).');
        }

        if (!$this->isForUs($query['resource'] ?? null)) {
            throw new Refused('The app asks for access to another address.');
        }

        if (strlen($query['state'] ?? '') > self::MAX_STATE) {
            throw new Refused('The request of the app is too long.');
        }

        return new Authorization($client, $target, $query['code_challenge'], $query['state'] ?? '');
    }

    /**
     * The user has agreed.
     *
     * @return string Where the browser must go now.
     */
    public function approve(Authorization $request, int $userId, string $access): string
    {
        if (!Access::isValid($access)) {
            throw new Refused('Choose what the app may do.');
        }

        $this->connections->cleanUp($this->now);

        $connection = $this->connections->add(
            $userId,
            hash('sha256', $request->client->id),
            $request->client->name,
            $request->host(),
            $access,
            $this->now
        );

        // The app must later name the same address again, so the proof covers it too.
        $code = $this->issue(
            Key::CODE,
            $connection,
            self::CODE_LIFETIME,
            self::proof($request->challenge, $request->redirectUri)
        );

        return $this->answer($request, ['code' => $code]);
    }

    /**
     * The user has not agreed.
     */
    public function deny(Authorization $request): string
    {
        return $this->answer($request, ['error' => 'access_denied']);
    }

    /**
     * @param array<string, mixed> $form The fields that the app has sent.
     */
    public function token(array $form): Response
    {
        $form = array_filter($form, 'is_string');

        try {
            $client = $this->nameClient($form['client_id'] ?? '');
        } catch (Refused $e) {
            return self::error(401, 'invalid_client', $e->getMessage());
        }

        if (!$this->isForUs($form['resource'] ?? null)) {
            return self::error(400, 'invalid_target', 'These keys only work for ' . $this->addresses->server());
        }

        return match ($form['grant_type'] ?? '') {
            'authorization_code' => $this->exchangeCode($client, $form),
            'refresh_token'      => $this->refresh($client, $form),
            default              => self::error(400, 'unsupported_grant_type', 'This grant_type is not supported'),
        };
    }

    /**
     * Whose request this is.
     */
    public function authenticate(Request $request): ?Connection
    {
        if (!preg_match('/^Bearer +([A-Za-z0-9_-]{43})$/Di', $request->header('authorization') ?? '', $match)) {
            return null;
        }

        $key = $this->connections->findKey(Key::ACCESS, hash('sha256', $match[1]));

        if ($key === null || $key->expires <= $this->now) {
            return null;
        }

        $this->connections->touch($key->connection->id, $this->now);

        return $key->connection;
    }

    /**
     * Tells an app without a valid key where to get one.
     */
    public function challenge(Request $request): Response
    {
        $where = $this->addresses->resourceMetadata();
        $scope = Access::scope(Access::DRAFT);
        $error = $request->header('authorization') === null ? '' : 'error="invalid_token", ';

        return Response::json(
            401,
            ['error' => 'unauthorized', 'error_description' => 'Sign in to use this server'],
            ['WWW-Authenticate' => "Bearer {$error}resource_metadata=\"$where\", scope=\"$scope\""]
        );
    }

    /**
     * @param array<string, string> $form
     */
    private function exchangeCode(Client $client, array $form): Response
    {
        $fingerprint = hash('sha256', $form['code'] ?? '');
        $key         = $this->connections->findKey(Key::CODE, $fingerprint);

        if ($key === null || !hash_equals($key->connection->client, hash('sha256', $client->id))) {
            return self::error(400, 'invalid_grant', 'The code is not valid');
        }

        // A code that is used twice may have been stolen, so nobody keeps access through it.
        if (!$this->connections->useKey($fingerprint, $this->now)) {
            $this->connections->remove($key->connection->id);

            return self::error(400, 'invalid_grant', 'The code was used already');
        }

        $challenge = Client::encode(hash('sha256', $form['code_verifier'] ?? '', true));

        if (
            $key->expires <= $this->now
            || !hash_equals($key->proof, self::proof($challenge, $form['redirect_uri'] ?? ''))
        ) {
            $this->connections->remove($key->connection->id);

            return self::error(400, 'invalid_grant', 'The code has expired or belongs to another request');
        }

        return $this->issuePair($key->connection);
    }

    /**
     * @param array<string, string> $form
     */
    private function refresh(Client $client, array $form): Response
    {
        $fingerprint = hash('sha256', $form['refresh_token'] ?? '');
        $key         = $this->connections->findKey(Key::REFRESH, $fingerprint);

        if (
            $key === null
            || $key->expires <= $this->now
            || !hash_equals($key->connection->client, hash('sha256', $client->id))
        ) {
            return self::error(400, 'invalid_grant', 'Connect the app again');
        }

        if (
            !$this->connections->useKey($fingerprint, $this->now)
            && $this->now - ($key->used ?? $this->now) > self::REFRESH_GRACE
        ) {
            $this->connections->remove($key->connection->id);

            return self::error(400, 'invalid_grant', 'This key was replaced already. Connect the app again');
        }

        return $this->issuePair($key->connection);
    }

    /**
     * @throws Refused
     */
    private function findClient(string $id): Client
    {
        if (!TrustedApps::isAddress($id)) {
            return Client::fromId($id, $this->secret);
        }

        return $this->apps?->load($id) ?? throw new Refused('The app has to register here first.');
    }

    /**
     * The same without loading anything, because strangers can send such an id. The connection says what it may do.
     *
     * @throws Refused If the domain was taken off the list, among others.
     */
    private function nameClient(string $id): Client
    {
        if (!TrustedApps::isAddress($id)) {
            return Client::fromId($id, $this->secret);
        }

        if ($this->apps === null) {
            throw new Refused('The app has to register here first.');
        }

        $this->apps->check($id);

        return Client::fromAddress($id);
    }

    private function issuePair(Connection $connection): Response
    {
        return Response::json(200, [
            'access_token'  => $this->issue(Key::ACCESS, $connection, self::ACCESS_LIFETIME),
            'token_type'    => 'Bearer',
            'expires_in'    => self::ACCESS_LIFETIME,
            'refresh_token' => $this->issue(Key::REFRESH, $connection, self::REFRESH_LIFETIME),
            'scope'         => Access::scope($connection->access),
        ]);
    }

    private function issue(string $kind, Connection $connection, int $lifetime, string $proof = ''): string
    {
        $key = Client::encode(random_bytes(32));

        $this->connections->addKey(
            hash('sha256', $key),
            new Key($kind, $connection, $this->now + $lifetime, null, $proof)
        );

        return $key;
    }

    /**
     * @param array<string, string> $values
     */
    private function answer(Authorization $request, array $values): string
    {
        $values += ($request->state === '' ? [] : ['state' => $request->state]) + ['iss' => $this->addresses->base];

        return $request->redirectUri . (str_contains($request->redirectUri, '?') ? '&' : '?')
            . http_build_query($values, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Apps should say which server they want keys for. Our keys never work anywhere else, so it may be missing.
     */
    private function isForUs(?string $resource): bool
    {
        return $resource === null || rtrim($resource, '/') === $this->addresses->server();
    }

    private static function proof(string $challenge, string $redirectUri): string
    {
        return hash('sha256', "$challenge $redirectUri");
    }

    private static function error(int $status, string $code, string $description): Response
    {
        return Response::json($status, ['error' => $code, 'error_description' => $description]);
    }
}
