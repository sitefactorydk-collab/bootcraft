<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Controller;

use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Router\Route;
use Sitefactory\Bootcraft\Administrator\Helper\EditorTasks;
use Sitefactory\Bootcraft\Administrator\Model\PartModel;
use Sitefactory\Bootcraft\Administrator\Part\Parts;

defined('_JEXEC') or die;

/**
 * Opens, saves and closes one header or footer. FormController checks the form token for its own tasks.
 */
class PartController extends FormController
{
    use EditorTasks;

    private const CONTEXT = 'com_bootcraft.edit.part';

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    private int $savedId = 0;

    /**
     * Saves the settings and opens the editor. A new one has to be saved first to have an id.
     */
    public function build(): bool
    {
        // FormController keeps it open for this user after "apply".
        $this->task = 'apply';

        if (!$this->save()) {
            return false;
        }

        $this->setMessage('');
        $this->setRedirect(Route::_(self::getEditorUrl($this->savedId), false));

        return true;
    }

    /**
     * Opens and reserves it. If somebody else is working on it, the user gets to know who, and stays in the list.
     *
     * @param   string|null  $key     The name of the key.
     * @param   string|null  $urlVar  The name of the key in the address.
     */
    public function edit($key = null, $urlVar = null): bool
    {
        $id = (int) (((array) $this->input->post->get('cid', [], 'int'))[0] ?? $this->input->getInt('id'));

        // Without the permission, FormController refuses it, and nobody needs to know more.
        if ($this->allowEdit(['id' => $id]) && ($other = $this->model()->reservedBy($id)) !== null) {
            $this->releaseEditId(self::CONTEXT, $id);
            $this->setMessage(PageController::describeReservation($other), 'warning');
            $this->setRedirect(self::listUrl());

            return false;
        }

        return parent::edit($key, $urlVar);
    }

    /**
     * Closes it. If somebody else has taken it over in the meantime, it stays reserved for that person.
     *
     * @param   string|null  $key  The name of the key.
     */
    public function cancel($key = null): bool
    {
        $this->checkToken();

        $id = $this->input->getInt('id', 0);

        if ($id > 0 && $this->model()->reservedBy($id) !== null) {
            $this->releaseEditId(self::CONTEXT, $id);
            $this->app->setUserState(self::CONTEXT . '.data', null);
            $this->setRedirect(self::listUrl());

            return true;
        }

        return parent::cancel($key);
    }

    /**
     * @param   int  $id  The header or footer. The address also reserves it for the user.
     */
    public static function getEditorUrl(int $id): string
    {
        return "index.php?option=com_bootcraft&task=part.edit&layout=builder&tmpl=component&id=$id";
    }

    protected static function kind(): string
    {
        return 'part';
    }

    /**
     * @param   array  $data  The header or footer.
     */
    protected function allowAdd($data = []): bool
    {
        return PartModel::admits($this->app->getIdentity());
    }

    /**
     * @param   array   $data  The header or footer.
     * @param   string  $key   The name of its key.
     */
    protected function allowEdit($data = [], $key = 'id'): bool
    {
        return $this->model()->canEdit((int) ($data[$key] ?? 0));
    }

    /**
     * A new one keeps its kind, also after something in the form was wrong.
     *
     * @param   int     $recordId  The header or footer.
     * @param   string  $urlVar    The name of the key in the address.
     */
    protected function getRedirectToItemAppend($recordId = null, $urlVar = 'id'): string
    {
        $append = parent::getRedirectToItemAppend($recordId, $urlVar);
        $kind   = $this->input->getCmd('kind') ?: ($this->input->post->get('jform', [], 'array')['kind'] ?? '');

        return !$recordId && in_array($kind, Parts::KINDS, true) ? "$append&kind=$kind" : $append;
    }

    /**
     * @param   BaseDatabaseModel  $model      The model that has saved it.
     * @param   array              $validData  What was saved.
     */
    protected function postSaveHook(BaseDatabaseModel $model, $validData = []): void
    {
        $this->savedId = (int) $model->getState('part.id');
    }

    private function model(): PartModel
    {
        return $this->getModel('Part', 'Administrator', ['ignore_request' => true]);
    }

    private static function listUrl(): string
    {
        return Route::_('index.php?option=com_bootcraft&view=parts', false);
    }
}
