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
use Sitefactory\Bootcraft\Administrator\Model\ModuleModel;

defined('_JEXEC') or die;

/**
 * Opens a layout that belongs to an article or a module in the editor, saves and closes it. Everything else about the
 * article or module stays in Joomla's own form.
 */
abstract class AttachedController extends BaseController
{
    use EditorTasks;

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    abstract protected function model(): ArticleModel|ModuleModel;

    /**
     * Where Joomla lists the articles or modules.
     */
    abstract protected static function listUrl(): string;

    /**
     * The name in the session for what the form has just saved. Something new has no number before.
     */
    public static function savedKey(): string
    {
        return 'com_bootcraft.' . static::kind() . '.saved';
    }

    /**
     * @param   int  $id  The article or module. The address also reserves it for the user.
     */
    public static function getEditorUrl(int $id): string
    {
        return 'index.php?option=com_bootcraft&task=' . static::kind() . ".edit&id=$id";
    }

    public static function getScreenUrl(int $id): string
    {
        return 'index.php?option=com_bootcraft&view=' . static::kind() . "&layout=builder&tmpl=component&id=$id";
    }

    /**
     * Opens and reserves it. If somebody else is working on it, the user gets to know who.
     */
    public function edit(): void
    {
        $id      = $this->input->getInt('id', 0) ?: (int) $this->app->getUserState(static::savedKey());
        $context = 'com_bootcraft.edit.' . static::kind();
        $model   = $this->model();
        $this->app->setUserState(static::savedKey(), null);

        if (!$model->canEdit($id)) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 'error');
            $this->setRedirect(static::listUrl());

            return;
        }

        $other = $model->reservedBy($id);

        if ($other !== null || !$model->checkout($id)) {
            $this->releaseEditId($context, $id);
            $this->setMessage(
                $other === null
                    ? Text::_('COM_BOOTCRAFT_ERROR_PAGE_RESERVED')
                    : PageController::describeReservation($other),
                'warning'
            );
            $this->setRedirect(static::listUrl());

            return;
        }

        $this->holdEditId($context, $id);

        // "Article saved." would lie on top of the editor. Warnings from the form stay.
        foreach ($this->app->getMessageQueue(true) as $message) {
            if ($message['type'] !== 'message') {
                $this->app->enqueueMessage($message['message'], $message['type']);
            }
        }

        $this->setRedirect(Route::_(static::getScreenUrl($id), false));
    }

    /**
     * Closes the editor. If somebody else has taken it over in the meantime, it stays reserved for them.
     */
    public function cancel(): void
    {
        $this->checkToken();

        $id      = $this->input->post->getInt('id', 0);
        $context = 'com_bootcraft.edit.' . static::kind();

        if ($this->checkEditId($context, $id)) {
            if ($this->model()->reservedBy($id) === null) {
                $this->model()->checkin($id);
            }

            $this->releaseEditId($context, $id);
        }

        $this->setRedirect(static::listUrl());
    }
}
