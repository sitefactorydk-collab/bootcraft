<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Controller;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Sitefactory\SFPageBuilder\Administrator\Extension\SFPageBuilderComponent;
use Sitefactory\SFPageBuilder\Administrator\Helper\JsonAnswer;
use Sitefactory\SFPageBuilder\Administrator\Model\PageModel;
use Sitefactory\SFPageBuilder\Administrator\Page\Conflict;
use Sitefactory\SFPageBuilder\Administrator\Page\PageHistory;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;

defined('_JEXEC') or die;

/**
 * Opens, saves and closes one page. FormController checks the form token for its own tasks.
 */
class PageController extends FormController
{
    use JsonAnswer;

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
     * Opens and reserves a page. If somebody else is working on it, the user gets to know who, and stays in the list.
     *
     * @param   string|null  $key     The name of the key.
     * @param   string|null  $urlVar  The name of the key in the address.
     */
    public function edit($key = null, $urlVar = null): bool
    {
        $id = (int) (((array) $this->input->post->get('cid', [], 'int'))[0] ?? $this->input->getInt('id'));

        // Without the permission, FormController refuses it, and nobody needs to know more.
        if ($this->allowEdit(['id' => $id]) && ($other = $this->model()->reservedBy($id)) !== null) {
            $this->releaseEditId('com_sfpagebuilder.edit.page', $id);
            $this->setMessage(self::describeReservation($other), 'warning');
            $this->setRedirect($this->listUrl());

            return false;
        }

        return parent::edit($key, $urlVar);
    }

    /**
     * Closes a page. If somebody else has taken it over in the meantime, it stays reserved for that person.
     *
     * @param   string|null  $key  The name of the key.
     */
    public function cancel($key = null): bool
    {
        $this->checkToken();

        $id = $this->input->getInt('id', 0);

        if ($id > 0 && $this->model()->reservedBy($id) !== null) {
            $this->releaseEditId('com_sfpagebuilder.edit.page', $id);
            $this->app->setUserState('com_sfpagebuilder.edit.page.data', null);
            $this->setRedirect($this->listUrl());

            return true;
        }

        return parent::cancel($key);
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

        $model = $this->model();
        $data  = [
            'id'          => $id,
            'content'     => $this->input->post->get('content', '', 'RAW'),
            'seenContent' => $this->input->post->getAlnum('revision', ''),
        ];

        if (!$model->save($data)) {
            if ($model->getConflict() !== null) {
                $this->answerConflict($model, $id, $model->getConflict());

                return;
            }

            $problems = $model->getProblems();
            $message  = $problems === []
                ? strip_tags((string) $model->getError())
                : Text::_('COM_SFPAGEBUILDER_ERROR_CONTENT_INVALID');
            $this->answer(422, ['problems' => $problems], $message);

            return;
        }

        // An administrator may have checked the page in while it was open here.
        $model->checkout($id);

        $content = $model->getStoredContent();
        $this->answer(200, ['page' => json_decode($content), 'revision' => PageModel::contentRevision($content)]);
    }

    /**
     * Lists the versions of a page for the editor.
     */
    public function versions(): void
    {
        $id = $this->readableId();

        if ($id === null) {
            return;
        }

        $current  = sha1($this->contentOf($id));
        $versions = [];

        foreach ($this->history()->all($id) as $i => $version) {
            $versions[] = [
                'id'        => $version['id'],
                'date'      => $version['date'],
                'by'        => $version['by'],
                'isCurrent' => $i === 0 && $version['hash'] === $current,
            ];
        }

        $this->answer(200, ['isOn' => PageHistory::isOn(), 'versions' => $versions]);
    }

    /**
     * Gives one version of a page to the editor. To restore it, the editor saves it like any other change, so
     * everything in it is checked again.
     */
    public function version(): void
    {
        $id = $this->readableId();

        if ($id === null) {
            return;
        }

        $content = $this->history()->content($id, $this->input->post->getInt('version', 0));

        if ($content === null) {
            $this->answer(404, ['problems' => []], Text::_('COM_SFPAGEBUILDER_ERROR_NO_VERSION'));

            return;
        }

        try {
            $this->answer(200, $this->component()->describe($this->model()->readContent($content)));
        } catch (InvalidPage) {
            $this->answer(422, ['problems' => []], Text::_('COM_SFPAGEBUILDER_ERROR_VERSION_DAMAGED'));
        }
    }

    /**
     * The page that the request is about, if the user may edit it. Otherwise, the answer is sent already.
     */
    private function readableId(): ?int
    {
        $id = $this->input->post->getInt('id', 0);

        if (!$this->checkToken('post', false)) {
            $this->answer(403, null, Text::_('JINVALID_TOKEN'));

            return null;
        }

        if ($id < 1 || !$this->allowEdit(['id' => $id])) {
            $this->answer(403, ['problems' => []], Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'));

            return null;
        }

        return $id;
    }

    /**
     * Tells the editor who has saved the page, and gives it what is saved now.
     */
    private function answerConflict(PageModel $model, int $id, Conflict $conflict): void
    {
        $content = $this->contentOf($id);

        try {
            $page = $model->readContent($content);
        } catch (InvalidPage) {
            // The user can still replace it.
            $page = null;
        }

        $this->answer(409, ['conflict' => [
            'by'       => $conflict->by,
            'date'     => $conflict->date,
            'isOpen'   => $conflict->isOpen,
            'revision' => PageModel::contentRevision($content),
            'stored'   => $page === null ? null : $this->component()->describe($page),
        ]], (string) $model->getError());
    }

    private function contentOf(int $id): string
    {
        $page = $this->model()->getTable();

        return $page->load($id) ? (string) $page->content : '';
    }

    public static function describeReservation(Conflict $other): string
    {
        return Text::sprintf(
            'COM_SFPAGEBUILDER_WARNING_PAGE_RESERVED',
            htmlspecialchars($other->by, ENT_QUOTES, 'UTF-8'),
            HTMLHelper::_('date', $other->date, Text::_('DATE_FORMAT_LC5'))
        );
    }

    private function history(): PageHistory
    {
        return new PageHistory(Factory::getContainer()->get(DatabaseInterface::class));
    }

    private function component(): SFPageBuilderComponent
    {
        return $this->app->bootComponent('com_sfpagebuilder');
    }

    private function model(): PageModel
    {
        return $this->getModel('Page', 'Administrator', ['ignore_request' => true]);
    }

    private function listUrl(): string
    {
        return Route::_('index.php?option=com_sfpagebuilder&view=pages', false);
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
}
