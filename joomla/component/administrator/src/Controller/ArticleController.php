<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Sitefactory\Bootcraft\Administrator\Helper\EditorTasks;
use Sitefactory\Bootcraft\Administrator\Model\ArticleModel;

defined('_JEXEC') or die;

/**
 * Opens the content of an article in the editor, saves and closes it. Everything else about the article stays in
 * Joomla's own form.
 */
class ArticleController extends BaseController
{
    use EditorTasks;

    /** The article that the form has just saved. A new one has no number before. */
    public const SAVED = 'com_bootcraft.article.saved';

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    /**
     * Opens and reserves an article. If somebody else is working on it, the user gets to know who.
     */
    public function edit(): void
    {
        $id    = $this->input->getInt('id', 0) ?: (int) $this->app->getUserState(self::SAVED);
        $model = $this->model();
        $this->app->setUserState(self::SAVED, null);

        if (!$model->canEdit($id)) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 'error');
            $this->setRedirect(self::listUrl());

            return;
        }

        $other = $model->reservedBy($id);

        if ($other !== null || !$model->checkout($id)) {
            $this->releaseEditId('com_bootcraft.edit.article', $id);
            $this->setMessage(
                $other === null
                    ? Text::_('COM_BOOTCRAFT_ERROR_PAGE_RESERVED')
                    : PageController::describeReservation($other),
                'warning'
            );
            $this->setRedirect(self::listUrl());

            return;
        }

        $this->holdEditId('com_bootcraft.edit.article', $id);

        // "Article saved." would lie on top of the editor. Warnings from the form stay.
        foreach ($this->app->getMessageQueue(true) as $message) {
            if ($message['type'] !== 'message') {
                $this->app->enqueueMessage($message['message'], $message['type']);
            }
        }

        $this->setRedirect(Route::_(self::getScreenUrl($id), false));
    }

    /**
     * Closes the editor. If somebody else has taken the article over in the meantime, it stays reserved for them.
     */
    public function cancel(): void
    {
        $this->checkToken();

        $id = $this->input->post->getInt('id', 0);

        if ($this->checkEditId('com_bootcraft.edit.article', $id)) {
            if ($this->model()->reservedBy($id) === null) {
                $this->model()->checkin($id);
            }

            $this->releaseEditId('com_bootcraft.edit.article', $id);
        }

        $this->setRedirect(self::listUrl());
    }

    /**
     * @param   int  $id  The article. The address also reserves it for the user.
     */
    public static function getEditorUrl(int $id): string
    {
        return "index.php?option=com_bootcraft&task=article.edit&id=$id";
    }

    public static function getScreenUrl(int $id): string
    {
        return "index.php?option=com_bootcraft&view=article&layout=builder&tmpl=component&id=$id";
    }

    private static function kind(): string
    {
        return 'article';
    }

    private function model(): ArticleModel
    {
        return $this->getModel('Article', 'Administrator', ['ignore_request' => true]);
    }

    private static function listUrl(): string
    {
        return Route::_('index.php?option=com_content&view=articles', false);
    }
}
