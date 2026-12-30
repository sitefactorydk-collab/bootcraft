<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Sitefactory\SFPageBuilder\Administrator\Helper\JsonAnswer;
use Sitefactory\SFPageBuilder\Administrator\Model\DesignModel;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Elements\Problem;
use Sitefactory\SFPageBuilder\Mcp\Refused;

defined('_JEXEC') or die;

/**
 * Saves the global colours and fonts. The editor calls this and gets JSON back.
 */
class DesignController extends BaseController
{
    use JsonAnswer;

    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    public function save(): void
    {
        if (!$this->checkToken('post', false)) {
            $this->answer(403, null, Text::_('JINVALID_TOKEN'));

            return;
        }

        /** @var DesignModel $model */
        $model = $this->getModel('Design');

        if (!$model->mayChange()) {
            $this->answer(403, ['problems' => []], Text::_('COM_SFPAGEBUILDER_DESIGN_ERROR_NOT_ALLOWED'));

            return;
        }

        try {
            $this->answer(200, $model->save(
                (string) $this->input->post->get('design', '', 'RAW'),
                $this->input->post->getCmd('revision', '')
            ));
        } catch (InvalidPage $e) {
            $problems = array_map(static fn (Problem $problem): array => [
                'path'    => $problem->path,
                'message' => (string) $problem,
            ], array_slice($e->problems, 0, 10));

            $this->answer(422, ['problems' => $problems], Text::_('COM_SFPAGEBUILDER_DESIGN_ERROR_INVALID'));
        } catch (Refused $e) {
            $this->answer(409, ['problems' => []], $e->getMessage());
        }
    }
}
