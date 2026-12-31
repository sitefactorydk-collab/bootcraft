<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Sitefactory\SFPageBuilder\Administrator\Extension\SFPageBuilderComponent;
use Sitefactory\SFPageBuilder\Administrator\Helper\JsonAnswer;
use Sitefactory\SFPageBuilder\Administrator\Model\LibraryModel;
use Sitefactory\SFPageBuilder\Administrator\Model\PageModel;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Elements\Templates;
use Sitefactory\SFPageBuilder\Mcp\Refused;

defined('_JEXEC') or die;

/**
 * Saved sections and page templates. The editor calls these tasks and gets JSON back.
 */
class LibraryController extends BaseController
{
    use JsonAnswer;

    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    public function all(): void
    {
        $this->run(function (LibraryModel $library): array {
            $templates = [];

            foreach (Templates::all() as $name => $template) {
                $key         = 'COM_SFPAGEBUILDER_TEMPLATE_' . strtoupper(str_replace('-', '_', $name));
                $templates[] = [
                    'id'          => $name,
                    'title'       => $this->translate("{$key}_TITLE", $template['title']),
                    'description' => $this->translate("{$key}_DESCRIPTION", $template['description']),
                ];
            }

            return ['sections' => $library->all(), 'templates' => $templates];
        });
    }

    public function section(): void
    {
        $this->run(fn (LibraryModel $library): array => $this->component()->describe(
            $library->read($this->input->post->getInt('section', 0))
        ));
    }

    public function template(): void
    {
        $this->run(function (): array {
            $template = Templates::all()[$this->input->post->getCmd('template', '')]
                ?? throw new Refused(Text::_('COM_SFPAGEBUILDER_LIBRARY_ERROR_NOT_FOUND'));

            return $this->component()->describe($this->component()->getPageReader()->readStored($template['page']));
        });
    }

    public function add(): void
    {
        $this->run(function (LibraryModel $library): array {
            $library->add(
                $this->input->post->getString('title', ''),
                (string) $this->input->post->get('content', '', 'RAW')
            );

            return ['done' => true];
        });
    }

    public function remove(): void
    {
        $this->run(function (LibraryModel $library): array {
            $library->remove($this->input->post->getInt('section', 0));

            return ['done' => true];
        });
    }

    /**
     * @param   callable(LibraryModel): array<string, mixed>  $do
     */
    private function run(callable $do): void
    {
        if (!$this->checkToken('post', false)) {
            $this->answer(403, null, Text::_('JINVALID_TOKEN'));

            return;
        }

        /** @var LibraryModel $library */
        $library = $this->getModel('Library', 'Administrator', ['ignore_request' => true]);

        if (!$library->mayUse()) {
            $this->answer(403, ['problems' => []], Text::_('COM_SFPAGEBUILDER_LIBRARY_ERROR_NOT_ALLOWED'));

            return;
        }

        try {
            $answer = $do($library);
        } catch (Refused $e) {
            $this->answer(422, ['problems' => []], $e->getMessage());

            return;
        } catch (InvalidPage $e) {
            $this->answer(
                422,
                ['problems' => PageModel::describeProblems($e->problems)],
                Text::_('COM_SFPAGEBUILDER_LIBRARY_ERROR_INVALID')
            );

            return;
        }

        $this->answer(200, $answer);
    }

    private function translate(string $key, string $english): string
    {
        return $this->app->getLanguage()->hasKey($key) ? Text::_($key) : $english;
    }

    private function component(): SFPageBuilderComponent
    {
        return $this->app->bootComponent('com_sfpagebuilder');
    }
}
