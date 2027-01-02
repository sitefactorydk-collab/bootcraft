<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Page\Conflict;
use Sitefactory\Bootcraft\Administrator\Page\EditableContent;
use Sitefactory\Bootcraft\Administrator\Page\PageHistory;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Renderer\FieldValues;
use Sitefactory\Bootcraft\Renderer\NoFields;

defined('_JEXEC') or die;

/**
 * What the editor calls while somebody works on a page, an article or a module. A controller that uses this needs a
 * method model() that returns an EditableContent with the methods getError() and checkout().
 */
trait EditorTasks
{
    use JsonAnswer;

    /**
     * "page", "article", "module" or "part".
     */
    abstract protected static function kind(): string;

    /**
     * The custom fields that the content can show.
     */
    protected function fields(int $id): FieldValues
    {
        return new NoFields();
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

        if (!$this->checkToken('post', false) || !$this->checkEditId('com_bootcraft.edit.' . static::kind(), $id)) {
            $this->answer(403, null, Text::_('JINVALID_TOKEN'));

            return;
        }

        if ($id < 1 || !$this->model()->canEdit($id)) {
            $this->answer(403, ['problems' => []], Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'));

            return;
        }

        $model   = $this->model();
        $isSaved = $model->saveContent(
            $id,
            (string) $this->input->post->get('content', '', 'RAW'),
            $this->input->post->getAlnum('revision', '')
        );

        if (!$isSaved) {
            if ($model->getConflict() !== null) {
                $this->answerConflict($model, $id, $model->getConflict());

                return;
            }

            $problems = $model->getProblems();
            $message  = $problems === []
                ? strip_tags((string) $model->getError())
                : Text::_('COM_BOOTCRAFT_ERROR_CONTENT_INVALID');
            $this->answer(422, ['problems' => $problems], $message);

            return;
        }

        // An administrator may have checked the page in while it was open here.
        $model->checkout($id);

        $saved = $model->getSaved();
        $this->answer(200, ['page' => json_decode($saved['content']), 'revision' => $saved['revision']]);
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

        $current  = sha1($this->model()->contentOf($id));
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
            $this->answer(404, ['problems' => []], Text::_('COM_BOOTCRAFT_ERROR_NO_VERSION'));

            return;
        }

        try {
            $this->answer(200, $this->component()->describe(
                $this->model()->readContent($content),
                $this->fields($id)
            ));
        } catch (InvalidPage) {
            $this->answer(422, ['problems' => []], Text::_('COM_BOOTCRAFT_ERROR_VERSION_DAMAGED'));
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

        if ($id < 1 || !$this->model()->canEdit($id)) {
            $this->answer(403, ['problems' => []], Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'));

            return null;
        }

        return $id;
    }

    /**
     * Tells the editor who has saved the page, and gives it what is saved now.
     */
    private function answerConflict(EditableContent $model, int $id, Conflict $conflict): void
    {
        $content = $model->contentOf($id);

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
            'revision' => $model->revisionOf($id),
            'stored'   => $page === null ? null : $this->component()->describe($page, $this->fields($id)),
        ]], (string) $model->getError());
    }

    private function history(): PageHistory
    {
        return new PageHistory(Factory::getContainer()->get(DatabaseInterface::class), static::kind());
    }

    private function component(): BootcraftComponent
    {
        return $this->app->bootComponent('com_bootcraft');
    }
}
