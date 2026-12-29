<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\View\Ai;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Database\DatabaseInterface;
use Sitefactory\SFPageBuilder\Administrator\Ai\Gate;
use Sitefactory\SFPageBuilder\Administrator\Controller\AiController;
use Sitefactory\SFPageBuilder\Administrator\Model\AiModel;
use Sitefactory\SFPageBuilder\Mcp\OAuth\Authorization;
use Sitefactory\SFPageBuilder\Mcp\Refused;

defined('_JEXEC') or die;

/**
 * The connected AI apps, and the question whether a new one may connect.
 */
class HtmlView extends BaseHtmlView
{
    /** @var object[] */
    protected array $connections = [];

    protected bool $seesAll = false;

    protected bool $isOn = false;

    protected bool $isSecure = false;

    /** What the user enters in the AI app. */
    protected string $address = '';

    /** What an app asks for. Null if it made a mistake. */
    protected ?Authorization $request = null;

    /** The same as it was sent, for the form. */
    protected string $rawRequest = '';

    /** In English, for the maker of the app. */
    protected string $mistake = '';

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        $this->isOn     = Gate::isOn();
        $this->isSecure = Gate::isSecure();
        $this->address  = Gate::addresses()->server();

        if ($this->getLayout() === 'connect') {
            $this->prepareRequest();
        } else {
            /** @var AiModel $model */
            $model             = $this->getModel();
            $this->connections = $model->getConnections();
            $this->seesAll     = $model->seesAll();
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    private function prepareRequest(): void
    {
        $app = Factory::getApplication();
        $app->getInput()->set('hidemainmenu', true);

        // No other website may show this screen inside its own, where a click could be stolen. The second header is
        // added to the policy of the website and does not replace it.
        $app->setHeader('X-Frame-Options', 'DENY', true);
        $app->setHeader('Content-Security-Policy', "frame-ancestors 'none'", false);

        if (!$this->isOn || !$this->isSecure) {
            return;
        }

        $this->rawRequest = $app->getInput()->get->getString('request', '');

        try {
            $server        = Gate::authorizationServer(Factory::getContainer()->get(DatabaseInterface::class));
            $this->request = AiController::readRequest($server, $this->rawRequest);
        } catch (Refused $e) {
            $this->mistake = $e->getMessage();
        }
    }

    private function addToolbar(): void
    {
        $title = $this->getLayout() === 'connect' ? 'COM_SFPAGEBUILDER_AI_CONNECT_TITLE' : 'COM_SFPAGEBUILDER_AI_TITLE';
        ToolbarHelper::title(Text::_('COM_SFPAGEBUILDER') . ': ' . Text::_($title), 'plug');

        if ($this->getLayout() === 'connect') {
            return;
        }

        $toolbar = $this->getDocument()->getToolbar();
        $toolbar->back('JTOOLBAR_BACK', 'index.php?option=com_sfpagebuilder&view=pages');

        $user = $this->getCurrentUser();

        if (
            $user->authorise('core.admin', 'com_sfpagebuilder')
            || $user->authorise('core.options', 'com_sfpagebuilder')
        ) {
            $toolbar->preferences('com_sfpagebuilder');
        }
    }
}
