<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Controller;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Sitefactory\Bootcraft\Administrator\Ai\Gate;
use Sitefactory\Bootcraft\Administrator\Element\ElementRepository;
use Sitefactory\Bootcraft\Administrator\Model\ArticleModel;
use Sitefactory\Bootcraft\Administrator\Model\ModuleModel;
use Sitefactory\Bootcraft\Administrator\Model\PageModel;
use Sitefactory\Bootcraft\Administrator\Model\PartModel;

defined('_JEXEC') or die;

/**
 * Shows the administration screens. Joomla's dispatcher checks core.manage before this runs.
 */
class DisplayController extends BaseController
{
    /**
     * Set explicitly, because Joomla cannot work it out from our namespace.
     *
     * @var string
     */
    protected $option = 'com_bootcraft';

    /**
     * @var string
     */
    protected $default_view = 'pages';

    /**
     * @param   bool   $cachable   Whether the view may be cached.
     * @param   array  $urlparams  Address parameters that belong to the cache key.
     */
    public function display($cachable = false, $urlparams = []): static
    {
        $id = $this->input->getInt('id', 0);

        $kind = $this->input->getCmd('view', $this->default_view);

        if (in_array($kind, ['part', 'parts'], true) && !PartModel::admits($this->app->getIdentity())) {
            throw new NotAllowed(Text::_('COM_BOOTCRAFT_PARTS_NOT_ALLOWED'), 403);
        }

        if (in_array($kind, ['page', 'part'], true)) {
            $list = Route::_("index.php?option=com_bootcraft&view={$kind}s", false);

            // The edit screen only opens through the "edit" and "add" tasks, which check the permissions.
            if (!$this->checkEditId("com_bootcraft.edit.$kind", $id)) {
                $this->setMessage(Text::sprintf('JLIB_APPLICATION_ERROR_UNHELD_ID', $id), 'error');
                $this->setRedirect($list);

                return $this;
            }

            // The address of the editor may be opened again after somebody else has taken the page over.
            if ($this->input->getCmd('layout') === 'builder') {
                /** @var PageModel|PartModel $model */
                $model = $this->getModel(ucfirst($kind), 'Administrator', ['ignore_request' => true]);
                $other = $model->reservedBy($id);

                if ($other !== null) {
                    $this->setMessage(PageController::describeReservation($other), 'warning');
                    $this->setRedirect($list);

                    return $this;
                }
            }
        }

        if (in_array($kind, ['article', 'module'], true)) {
            /** @var ArticleModel|ModuleModel $model */
            $model = $this->getModel(ucfirst($kind), 'Administrator', ['ignore_request' => true]);

            // The same for an article or a module. Opening it again checks everything, and says what is wrong.
            if (
                !$this->checkEditId("com_bootcraft.edit.$kind", $id)
                || !$model->canEdit($id)
                || $model->reservedBy($id) !== null
            ) {
                $url = $kind === 'article'
                    ? ArticleController::getEditorUrl($id)
                    : ModuleController::getEditorUrl($id);
                $this->setRedirect(Route::_($url, false));

                return $this;
            }
        }

        // Without AI access, the screen still opens and says how to switch it on.
        if ($this->input->getCmd('view') === 'ai' && !Gate::admits($this->app->getIdentity())) {
            throw new NotAllowed(Text::_('COM_BOOTCRAFT_AI_NOT_ALLOWED'), 403);
        }

        if (
            in_array($this->input->getCmd('view'), ['element', 'elements'], true)
            && !ElementRepository::admits($this->app->getIdentity())
        ) {
            throw new NotAllowed(Text::_('COM_BOOTCRAFT_ELEMENTS_NOT_ALLOWED'), 403);
        }

        return parent::display($cachable, $urlparams);
    }
}
