<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Site\View\Canvas;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Sitefactory\SFPageBuilder\Site\Service\BootstrapCss;

defined('_JEXEC') or die;

/**
 * An empty page in the template of the website. The editor takes the style sheets for its preview from here, because
 * only the website itself knows which ones its template loads. There is nothing on it that visitors may not see.
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        $this->getDocument()->setMetaData('robots', 'noindex, nofollow');

        BootstrapCss::apply(
            $this->getDocument(),
            (string) ComponentHelper::getParams('com_sfpagebuilder')->get('load_bootstrap', 'auto'),
            Factory::getApplication()->getDispatcher()
        );

        parent::display($tpl);
    }
}
