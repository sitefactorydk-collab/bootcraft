<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Controller;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Sitefactory\SFPageBuilder\Administrator\Ai\Gate;
use Sitefactory\SFPageBuilder\Administrator\Element\ElementRepository;
use Sitefactory\SFPageBuilder\Administrator\Model\AiModel;
use Sitefactory\SFPageBuilder\Administrator\Model\PageModel;
use Sitefactory\SFPageBuilder\Mcp\Access;
use Sitefactory\SFPageBuilder\Mcp\OAuth\Authorization;
use Sitefactory\SFPageBuilder\Mcp\OAuth\AuthorizationServer;
use Sitefactory\SFPageBuilder\Mcp\OAuth\Client;
use Sitefactory\SFPageBuilder\Mcp\Refused;

defined('_JEXEC') or die;

/**
 * Connects AI apps and withdraws their access.
 */
class AiController extends BaseController
{
    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    public function allow(): void
    {
        $this->checkToken();

        $user   = $this->app->getIdentity();
        $access = $this->input->post->getString('access', '');

        // The screen only offers this to users who may make elements. It is checked again on every request.
        if ($this->input->post->getBool('elements') && $user->authorise(ElementRepository::CREATE, $this->option)) {
            $access .= ' ' . Access::ELEMENTS;
        }

        // The same for raw HTML.
        if ($this->input->post->getBool('html') && $user->authorise(PageModel::HTML, $this->option)) {
            $access .= ' ' . Access::HTML;
        }

        $this->answer(static fn (AuthorizationServer $server, Authorization $request): string => $server->approve(
            $request,
            (int) $user->id,
            $access
        ));
    }

    public function deny(): void
    {
        $this->checkToken();

        $this->answer(static fn (AuthorizationServer $server, Authorization $request): string
            => $server->deny($request));
    }

    public function withdraw(): void
    {
        $this->checkToken();

        if (!Gate::admits($this->app->getIdentity())) {
            throw new NotAllowed(Text::_('COM_SFPAGEBUILDER_AI_NOT_ALLOWED'), 403);
        }

        /** @var AiModel $model */
        $model = $this->getModel('Ai', 'Administrator');

        if ($model->withdraw($this->input->post->getInt('id', 0))) {
            $this->setMessage(Text::_('COM_SFPAGEBUILDER_AI_WITHDRAWN'));
        }

        $this->setRedirect(Route::_('index.php?option=com_sfpagebuilder&view=ai', false));
    }

    /**
     * What the app has asked for. The address of the consent screen holds it, and so does the form on it. It is
     * checked every time, because both could be changed.
     *
     * @throws Refused
     */
    public static function readRequest(AuthorizationServer $server, string $request): Authorization
    {
        $query = json_decode(Client::decode($request), true, 2);

        return $server->readAuthorization(is_array($query) ? $query : []);
    }

    /**
     * @param   callable(AuthorizationServer, Authorization): string  $answer  Gives the address of the app.
     */
    private function answer(callable $answer): void
    {
        if (!Gate::isOn() || !Gate::isSecure() || !Gate::admits($this->app->getIdentity())) {
            throw new NotAllowed(Text::_('COM_SFPAGEBUILDER_AI_NOT_ALLOWED'), 403);
        }

        try {
            $server = Gate::authorizationServer(Factory::getContainer()->get(DatabaseInterface::class));
            $target = $answer($server, self::readRequest($server, $this->input->post->getString('request', '')));
        } catch (Refused $e) {
            $this->setMessage(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_sfpagebuilder&view=ai', false));

            return;
        }

        // The answer can hold a code, so nothing on the way may keep it.
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $this->app->setHeader('Referrer-Policy', 'no-referrer', true);
        $this->app->redirect($target, 303);
    }
}
