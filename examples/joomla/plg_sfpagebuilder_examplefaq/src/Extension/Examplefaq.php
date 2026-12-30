<?php

/**
 * @package    Example FAQ
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Example\Plugin\SFPageBuilder\Examplefaq\Extension;

use Example\Plugin\SFPageBuilder\Examplefaq\Output\FaqOutput;
use Joomla\CMS\Plugin\CMSPlugin;
use Sitefactory\SFPageBuilder\Renderer\ElementOutput;
use Sitefactory\SFPageBuilder\Renderer\OutputProvider;

defined('_JEXEC') or die;

/**
 * SF Page Builder finds the element in the folder "elements". It only starts this plugin when the element is shown.
 */
final class Examplefaq extends CMSPlugin implements OutputProvider
{
    public function getOutput(string $type): ?ElementOutput
    {
        return $type === 'example/faq' ? new FaqOutput() : null;
    }
}
