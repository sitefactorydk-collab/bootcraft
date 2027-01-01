<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Controller;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Router\Route;
use Sitefactory\Bootcraft\Administrator\Helper\EditorTasks;
use Sitefactory\Bootcraft\Administrator\Model\PageModel;
use Sitefactory\Bootcraft\Administrator\Page\Conflict;

defined('_JEXEC') or die;

/**
 * Opens, saves and closes one page. FormController checks the form token for its own tasks.
 */
class PageController extends FormController
{
    use EditorTasks;

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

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
            $this->releaseEditId('com_bootcraft.edit.page', $id);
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
            $this->releaseEditId('com_bootcraft.edit.page', $id);
            $this->app->setUserState('com_bootcraft.edit.page.data', null);
            $this->setRedirect($this->listUrl());

            return true;
        }

        return parent::cancel($key);
    }

    public static function describeReservation(Conflict $other): string
    {
        return Text::sprintf(
            'COM_BOOTCRAFT_WARNING_PAGE_RESERVED',
            htmlspecialchars($other->by, ENT_QUOTES, 'UTF-8'),
            HTMLHelper::_('date', $other->date, Text::_('DATE_FORMAT_LC5'))
        );
    }

    protected static function kind(): string
    {
        return 'page';
    }

    private function model(): PageModel
    {
        return $this->getModel('Page', 'Administrator', ['ignore_request' => true]);
    }

    private function listUrl(): string
    {
        return Route::_('index.php?option=com_bootcraft&view=pages', false);
    }

    /**
     * @param   int  $id  The page. The address also reserves it for the user.
     */
    public static function getEditorUrl(int $id): string
    {
        return "index.php?option=com_bootcraft&task=page.edit&layout=builder&tmpl=component&id=$id";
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
