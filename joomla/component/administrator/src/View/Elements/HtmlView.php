<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\View\Elements;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Database\DatabaseInterface;
use Sitefactory\SFPageBuilder\Administrator\Element\ElementRepository;
use Sitefactory\SFPageBuilder\Mcp\ElementRecord;

defined('_JEXEC') or die;

/**
 * The elements that were made on this website.
 */
class HtmlView extends BaseHtmlView
{
    /** @var ElementRecord[] */
    protected array $records = [];

    /** @var array<string, array{string, string}> Type => what is wrong with it, and the revision. */
    protected array $damaged = [];

    protected bool $canImport = false;

    protected bool $canDelete = false;

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        $db              = Factory::getContainer()->get(DatabaseInterface::class);
        $elements        = new ElementRepository($db, $this->getCurrentUser());
        $this->records   = $elements->all();
        $this->damaged   = $elements->damaged();
        $this->canImport = $elements->may(ElementRepository::CREATE);
        $this->canDelete = $elements->may(ElementRepository::APPROVE);

        ToolbarHelper::title(Text::_('COM_SFPAGEBUILDER') . ': ' . Text::_('COM_SFPAGEBUILDER_ELEMENTS'), 'cubes');
        $this->getDocument()->getToolbar()->back('JTOOLBAR_BACK', 'index.php?option=com_sfpagebuilder&view=pages');

        parent::display($tpl);
    }
}
