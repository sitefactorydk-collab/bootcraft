<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Api\Controller;

use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Sitefactory\Bootcraft\Administrator\Ai\Gate;
use Sitefactory\Bootcraft\Administrator\Ai\SitePages;
use Sitefactory\Bootcraft\Administrator\Element\ElementRepository;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Model\PageModel;
use Sitefactory\Bootcraft\Mcp\Access;
use Sitefactory\Bootcraft\Mcp\Http\Request;
use Sitefactory\Bootcraft\Mcp\Http\Response;
use Sitefactory\Bootcraft\Mcp\OAuth\AuthorizationServer;
use Sitefactory\Bootcraft\Mcp\OAuth\Client;
use Sitefactory\Bootcraft\Mcp\Refused;
use Sitefactory\Bootcraft\Mcp\Server;
use Sitefactory\Bootcraft\Mcp\Tools;
use Sitefactory\Bootcraft\Site\Service\SiteLinks;
use Sitefactory\Bootcraft\Site\Service\SiteNavigation;
use Sitefactory\Bootcraft\Site\Service\SiteVisitorTools;
use Throwable;

defined('_JEXEC') or die;

/**
 * The addresses for AI apps. The plugin "Web Services - Bootcraft" gives them to Joomla.
 *
 * Joomla does not check a login here ("public" in the plugin), because apps have their own keys. mcp() checks them.
 */
class AiController extends BaseController
{
    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    /** The parameters of a request to connect. The names are part of OAuth. */
    private const PARAMETERS = [
        'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'resource', 'state',
    ];

    public function mcp(): void
    {
        $this->respond(function (AuthorizationServer $server, Request $request): Response {
            if (!$this->isFromHere($request->header('origin'))) {
                return Server::error(403, null, -32600, 'Requests from other websites are not accepted');
            }

            $connection = $server->authenticate($request);

            if ($connection === null) {
                return $server->challenge($request);
            }

            $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($connection->userId);

            if (!Gate::admits($user)) {
                return Server::error(403, null, -32600, 'The user of this connection may not use AI access any more');
            }

            // From here on, Joomla treats the request as one of this user. Its text filter asks the session for the
            // user. In the API, a session only lasts for one request and sets no cookie.
            $this->app->loadIdentity($user);
            $this->app->getSession()->set('user', $user);

            /** @var BootcraftComponent $component */
            $component = $this->app->bootComponent('com_bootcraft');
            $pages     = new SitePages(
                $component->getMVCFactory(),
                $user,
                Access::allows($connection->access, Access::HTML)
            );
            $renderer  = $component->getRenderer(
                new SiteLinks(),
                navigation: new SiteNavigation($this->app),
                tools: new SiteVisitorTools($this->app)
            );
            $elements  = $user->authorise(ElementRepository::CREATE, 'com_bootcraft')
                ? new ElementRepository(Factory::getContainer()->get(DatabaseInterface::class), $user)
                : null;
            $tools     = new Tools(
                $component->getElements(),
                $pages,
                $connection->access,
                $renderer,
                $elements,
                $component->getDesign(),
                (bool) $user->authorise(PageModel::HTML, 'com_bootcraft')
            );

            return (new Server($tools, Text::_('COM_BOOTCRAFT'), self::version()))->handle($request);
        });
    }

    public function resourceMetadata(): void
    {
        $this->respond(fn (AuthorizationServer $server): Response => $server->resourceMetadata(
            Text::_('COM_BOOTCRAFT') . ', ' . $this->app->get('sitename')
        ));
    }

    public function serverMetadata(): void
    {
        $this->respond(static fn (AuthorizationServer $server): Response => $server->serverMetadata());
    }

    public function keys(): void
    {
        $this->respond(static fn (): Response => Response::json(200, ['keys' => []]));
    }

    public function register(): void
    {
        $this->respond(static fn (AuthorizationServer $server, Request $request): Response
            => $server->register($request));
    }

    public function token(): void
    {
        $this->respond(function (AuthorizationServer $server): Response {
            $form = [];

            foreach (
                [
                    'grant_type', 'client_id', 'code', 'code_verifier', 'redirect_uri', 'refresh_token', 'resource',
                ] as $name
            ) {
                $form[$name] = $this->input->post->get($name, null, 'RAW');
            }

            return $server->token($form);
        });
    }

    /**
     * Sends the user to the administration, where Joomla asks for the login if needed. The consent screen checks
     * everything.
     */
    public function authorize(): void
    {
        $this->respond(function (): Response {
            $query = [];

            foreach (self::PARAMETERS as $name) {
                $value = $this->input->get->get($name, null, 'RAW');

                if (is_string($value)) {
                    $query[$name] = $value;
                }
            }

            $request = Client::encode((string) json_encode($query, JSON_INVALID_UTF8_SUBSTITUTE));

            return new Response(302, '', [
                'Location'      => Uri::root()
                    . "administrator/index.php?option=com_bootcraft&view=ai&layout=connect&request=$request",
                'Cache-Control' => 'no-store',
            ]);
        });
    }

    /**
     * @param   callable(AuthorizationServer, Request): Response  $answer
     */
    private function respond(callable $answer): void
    {
        try {
            $response = match (true) {
                !Gate::isOn()     => Response::json(403, ['error' => 'AI access is switched off on this website']),
                !Gate::isSecure() => Response::json(403, ['error' => 'AI access needs https']),
                default           => $answer(
                    Gate::authorizationServer(Factory::getContainer()->get(DatabaseInterface::class)),
                    $this->readRequest()
                ),
            };
        } catch (Refused $e) {
            $response = Response::json(500, ['error' => $e->getMessage()]);
        } catch (Throwable $e) {
            // The details are for the administrator. They could tell an app too much.
            Log::add("AI access: $e", Log::ERROR, 'com_bootcraft');
            $response = Server::error(
                500,
                null,
                -32603,
                'Something went wrong on the website. See its log com_bootcraft.php.'
            );
        }

        $this->app->setHeader('status', (string) $response->status, true);

        foreach ($response->headers as $name => $value) {
            $this->app->setHeader($name, $value, true);
        }

        $this->app->sendHeaders();

        echo $response->body;

        $this->app->close();
    }

    private function readRequest(): Request
    {
        $server  = $this->input->server;
        $headers = [];

        foreach (['origin', 'mcp-protocol-version', 'mcp-method', 'mcp-name'] as $name) {
            $headers[$name] = $server->get('HTTP_' . strtoupper(str_replace('-', '_', $name)), null, 'RAW');
        }

        // Some web servers keep this header away from PHP, and put it in another place.
        $headers['authorization'] = $server->get('HTTP_AUTHORIZATION', null, 'RAW')
            ?? $server->get('REDIRECT_HTTP_AUTHORIZATION', null, 'RAW')
            ?? (function_exists('apache_request_headers')
                ? array_change_key_case(apache_request_headers())['authorization'] ?? null
                : null);

        return new Request(
            $server->getString('REQUEST_METHOD', 'GET'),
            array_filter($headers, 'is_string'),
            (string) file_get_contents('php://input')
        );
    }

    /**
     * AI apps ask from their own servers or programs, and those send no origin. Browsers do.
     */
    private function isFromHere(?string $origin): bool
    {
        return $origin === null || $origin === Uri::getInstance()->toString(['scheme', 'host', 'port']);
    }

    private static function version(): string
    {
        $record = ExtensionHelper::getExtensionRecord('com_bootcraft', 'component');

        return (string) (json_decode($record->manifest_cache ?? '')->version ?? '');
    }
}
