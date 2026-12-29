<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use Sitefactory\SFPageBuilder\Administrator\Model\PageModel;

defined('_JEXEC') or die;

/**
 * Opens, saves and closes one page. FormController checks the form token for its own tasks.
 */
class PageController extends FormController
{
    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    private int $savedId = 0;

    /**
     * Saves the settings and opens the page in the editor. A new page has to be saved first to have an id.
     */
    public function build(): bool
    {
        // FormController keeps the page open for this user after "apply".
        $this->task = 'apply';

        if (!$this->save()) {
            return false;
        }

        $this->setMessage('');
        $this->setRedirect(Route::_(self::getEditorUrl($this->savedId), false));

        return true;
    }

    /**
     * Saves only the content of a page. The editor calls this and gets JSON back.
     *
     * Without "data" in the answer, the editor asks for a new form token and tries again. This happens after the user
     * had to log in again.
     */
    public function saveContent(): void
    {
        $id = $this->input->post->getInt('id', 0);

        if (!$this->checkToken('post', false) || !$this->checkEditId('com_sfpagebuilder.edit.page', $id)) {
            $this->answer(403, null, Text::_('JINVALID_TOKEN'));

            return;
        }

        if ($id < 1 || !$this->allowEdit(['id' => $id])) {
            $this->answer(403, ['problems' => []], Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'));

            return;
        }

        /** @var PageModel $model */
        $model = $this->getModel();

        if (!$model->save(['id' => $id, 'content' => $this->input->post->get('content', '', 'RAW')])) {
            $problems = $model->getProblems();
            $message  = $problems === []
                ? strip_tags((string) $model->getError())
                : Text::_('COM_SFPAGEBUILDER_ERROR_CONTENT_INVALID');
            $this->answer(422, ['problems' => $problems], $message);

            return;
        }

        $this->answer(200, ['page' => json_decode((string) $model->getItem($id)->content)]);
    }

    /**
     * @param   int  $id  The page. The address also reserves it for the user.
     */
    public static function getEditorUrl(int $id): string
    {
        return "index.php?option=com_sfpagebuilder&task=page.edit&layout=builder&tmpl=component&id=$id";
    }

    /**
     * @param   array   $data  The page.
     * @param   string  $key   The name of its key.
     */
    protected function allowEdit($data = [], $key = 'id'): bool
    {
        return $this->getModel()->canEdit((int) ($data[$key] ?? 0));
    }

    /**
     * @param   BaseDatabaseModel  $model      The model that has saved the page.
     * @param   array              $validData  What was saved.
     */
    protected function postSaveHook(BaseDatabaseModel $model, $validData = []): void
    {
        $this->savedId = (int) $model->getState('page.id');
    }

    /**
     * @param   array<string, mixed>|null  $data
     */
    private function answer(int $status, ?array $data, string $message = ''): void
    {
        $this->app->setHeader('status', (string) $status, true);
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->allowCache(false);
        $this->app->sendHeaders();

        echo new JsonResponse($data, $message, $status !== 200, true);

        $this->app->close();
    }
}
