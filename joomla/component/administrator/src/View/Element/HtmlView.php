<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\View\Element;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Sitefactory\SFPageBuilder\Administrator\Element\ElementRepository;
use Sitefactory\SFPageBuilder\Administrator\Extension\SFPageBuilderComponent;
use Sitefactory\SFPageBuilder\Elements\CustomElement;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\Samples;
use Sitefactory\SFPageBuilder\Mcp\ElementRecord;
use Sitefactory\SFPageBuilder\Mcp\Refused;
use Sitefactory\SFPageBuilder\Site\Service\SiteLinks;

defined('_JEXEC') or die;

/**
 * One element that was made on this website: a preview, and everything it contains, for the person who approves it.
 */
class HtmlView extends BaseHtmlView
{
    protected ElementRecord $record;

    protected bool $canApprove = false;

    protected bool $canDiscard = false;

    protected bool $canDelete = false;

    protected bool $hasNewScript = false;

    /**
     * The parts of the element as text, to be escaped. The approved text is null if nothing is approved.
     *
     * @var array<string, array{string, ?string}> Key of the title => the newest text, and the approved one.
     */
    protected array $parts = [];

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        $app      = Factory::getApplication();
        $db       = Factory::getContainer()->get(DatabaseInterface::class);
        $elements = new ElementRepository($db, $this->getCurrentUser());
        $type     = CustomElement::VENDOR . '/' . $app->getInput()->getCmd('name', '');

        try {
            $this->record = $elements->get($type) ?? throw new Refused(
                Text::sprintf('COM_SFPAGEBUILDER_ELEMENT_ERROR_NOT_FOUND', $type)
            );
        } catch (Refused $e) {
            // Joomla escapes it.
            throw new RuntimeException($e->getMessage(), 404);
        }

        // No other website may show this screen inside its own, where a click on "Approve" could be stolen.
        $app->setHeader('X-Frame-Options', 'DENY', true);
        $app->setHeader('Content-Security-Policy', "frame-ancestors 'none'", false);

        $draft              = $this->record->draft;
        $this->hasNewScript = $draft !== null && ElementRecord::hasNewScript($draft, $this->record->approved);
        $this->canApprove   = $draft !== null && $elements->may(ElementRepository::APPROVE)
            && (!$this->hasNewScript || $elements->may(ElementRepository::CODE));
        $this->canDiscard   = $draft !== null && $elements->may(ElementRepository::CREATE);
        $this->canDelete    = $elements->may(ElementRepository::APPROVE);

        $newest = self::texts($this->record->newest());
        $before = $this->record->approved === null ? [] : self::texts($this->record->approved);

        foreach ($newest as $title => $text) {
            $this->parts[$title] = [$text, $before[$title] ?? null];
        }

        $this->preparePreview();

        $title = Text::sprintf('COM_SFPAGEBUILDER_ELEMENT_TITLE', $this->record->newest()->definition->title);
        ToolbarHelper::title(Text::_('COM_SFPAGEBUILDER') . ': ' . $this->escape($title), 'cubes');
        $this->getDocument()->getToolbar()
            ->back('JTOOLBAR_BACK', 'index.php?option=com_sfpagebuilder&view=elements');

        parent::display($tpl);
    }

    /**
     * The preview is an empty page of the website with the element in it, in a frame that runs no JavaScript.
     */
    private function preparePreview(): void
    {
        /** @var SFPageBuilderComponent $component */
        $component = Factory::getApplication()->bootComponent('com_sfpagebuilder');
        $newest    = $this->record->newest();
        $registry  = $component->getElements()->with($newest->definition);
        $renderer  = $component->getRenderer(new SiteLinks())->with($registry);

        $assets = $this->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_sfpagebuilder');
        $assets->useScript('com_sfpagebuilder.element-preview');

        $this->getDocument()->addScriptOptions('com_sfpagebuilder.element-preview', [
            'canvasUrl'    => Uri::root() . 'index.php?option=com_sfpagebuilder&view=canvas&tmpl=component',
            'bootstrapUrl' => Uri::root() . 'media/vendor/bootstrap/css/bootstrap.min.css',
            'html'         => $renderer->render(new Page([Samples::example($newest->definition)])),
            'css'          => $newest->style,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function texts(CustomElement $element): array
    {
        return [
            'COM_SFPAGEBUILDER_ELEMENT_PART_SCRIPT'     => $element->script,
            'COM_SFPAGEBUILDER_ELEMENT_PART_CSS'        => $element->style,
            'COM_SFPAGEBUILDER_ELEMENT_PART_DEFINITION' => (string) json_encode(
                $element->data,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ),
        ];
    }
}
