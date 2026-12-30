<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Model;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\ParameterType;
use RuntimeException;
use Sitefactory\SFPageBuilder\Administrator\Extension\SFPageBuilderComponent;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Problem;

defined('_JEXEC') or die;

/**
 * One page: its settings and its content.
 */
class PageModel extends AdminModel
{
    /** The permission for raw HTML. */
    public const HTML = 'html.edit';

    private const SHOWN_PROBLEMS = 10;

    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    /**
     * @var string
     */
    protected $text_prefix = 'COM_SFPAGEBUILDER_PAGES';

    /**
     * @var string
     */
    public $typeAlias = 'com_sfpagebuilder.page';

    /** @var Problem[] */
    private array $problems = [];

    private bool $isHtmlRefused = false;

    /**
     * Whether the user may edit a page. "Edit own" is enough for pages that the user has created.
     */
    public function canEdit(int $id): bool
    {
        $user  = $this->getCurrentUser();
        $asset = $id > 0 ? "com_sfpagebuilder.page.$id" : 'com_sfpagebuilder';

        if ($user->authorise('core.edit', $asset)) {
            return true;
        }

        if ($id < 1 || $user->guest || !$user->authorise('core.edit.own', $asset)) {
            return false;
        }

        $table = $this->getTable();

        return $table->load($id) && (int) $table->created_by === (int) $user->id;
    }

    /**
     * Whether raw HTML can be added and changed here. Without it, what is on a page already can stay.
     */
    public function mayUseHtml(): bool
    {
        return !$this->isHtmlRefused && $this->getCurrentUser()->authorise(self::HTML, $this->option);
    }

    /**
     * From now on, raw HTML is refused even if the user may use it. AI apps need more than the permission of the user.
     */
    public function refuseHtml(): void
    {
        $this->isHtmlRefused = true;
    }

    /**
     * @param   array  $data      Values for the form.
     * @param   bool   $loadData  Whether the form loads its own values.
     *
     * @return  Form|bool
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm(
            'com_sfpagebuilder.page',
            'page',
            ['control' => 'jform', 'load_data' => $loadData]
        );

        if (!$form) {
            return false;
        }

        // While saving, the id is in $data. While the form is shown, it is in the state of the model.
        $record = (object) ['id' => (int) ($data['id'] ?? $this->getState('page.id'))];

        if (!$this->canEditState($record)) {
            foreach (['published', 'publish_up', 'publish_down'] as $field) {
                $form->setFieldAttribute($field, 'disabled', 'true');
                $form->setFieldAttribute($field, 'filter', 'unset');
            }
        }

        return $form;
    }

    /**
     * Only administrators of the component may change who can do what. Joomla does not check this by itself.
     *
     * @param   array  $data  The page.
     */
    public function save($data): bool
    {
        $this->problems = [];

        if (!$this->getCurrentUser()->authorise('core.admin', $this->option)) {
            unset($data['rules']);
        }

        return parent::save($data);
    }

    /**
     * Turns saved content into a page.
     *
     * @throws InvalidPage
     */
    public function readContent(string $content): Page
    {
        return $this->getPageReader()->readStored($content);
    }

    /**
     * What was wrong with the content when it was saved last. The texts are not escaped.
     *
     * @return  list<array{path: string, message: string}>
     */
    public function getProblems(): array
    {
        return array_map(
            static fn (Problem $problem): array => ['path' => $problem->path, 'message' => self::text($problem)],
            array_slice($this->problems, 0, self::SHOWN_PROBLEMS)
        );
    }

    protected function loadFormData(): object
    {
        $data = $this->getItem();

        // The settings form does not hold the content. The editor saves it on its own.
        unset($data->content);

        if (!$data->id) {
            $data->access = Factory::getApplication()->get('access', 1);
        }

        // What the user typed, if it could not be saved.
        $typed = Factory::getApplication()->getUserState('com_sfpagebuilder.edit.page.data');

        foreach ((array) $typed as $name => $value) {
            $data->$name = $value;
        }

        $this->preprocessData('com_sfpagebuilder.page', $data);

        return $data;
    }

    /**
     * Checks the content. Everything that is saved comes through here, whether it was sent by a form or not.
     *
     * @param   \Sitefactory\SFPageBuilder\Administrator\Table\PageTable  $table  The page.
     *
     * @throws  RuntimeException
     */
    protected function prepareTable($table): void
    {
        $saved   = $table->id ? $this->savedContent((int) $table->id) : null;
        $content = trim((string) $table->content);

        $table->published ??= 0;

        if ($content === '') {
            $table->content = (new Page([]))->toJson();

            return;
        }

        if ($content === $saved) {
            return;
        }

        try {
            $before = $saved === null ? null : $this->readContent($saved);
        } catch (InvalidPage) {
            // The saved content is damaged. The user must be able to replace it.
            $before = null;
        }

        try {
            $table->content = $this->getPageReader()
                ->read($content, $before, ComponentHelper::filterText(...), $this->mayUseHtml())
                ->toJson();
        } catch (InvalidPage $e) {
            $this->problems = $e->problems;

            throw new RuntimeException($this->describe($e->problems));
        }
    }

    /**
     * Pages are deleted from the trash only.
     *
     * @param   object  $record  The page.
     */
    protected function canDelete($record): bool
    {
        return !empty($record->id)
            && (int) $record->published === -2
            && $this->getCurrentUser()->authorise('core.delete', 'com_sfpagebuilder.page.' . (int) $record->id);
    }

    /**
     * @param   object  $record  The page.
     */
    protected function canEditState($record): bool
    {
        return $this->getCurrentUser()->authorise(
            'core.edit.state',
            empty($record->id) ? 'com_sfpagebuilder' : 'com_sfpagebuilder.page.' . (int) $record->id
        );
    }

    private function getPageReader(): PageReader
    {
        /** @var SFPageBuilderComponent $component */
        $component = Factory::getApplication()->bootComponent('com_sfpagebuilder');

        return $component->getPageReader();
    }

    private function savedContent(int $id): ?string
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('content'))
            ->from($db->quoteName('#__sfpagebuilder_pages'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadResult();
    }

    /**
     * Messages in Joomla may contain HTML, and problems can quote what the user sent.
     *
     * @param   Problem[]  $problems
     */
    private function describe(array $problems): string
    {
        $lines = [Text::_('COM_SFPAGEBUILDER_ERROR_CONTENT_INVALID')];

        foreach (array_slice($problems, 0, self::SHOWN_PROBLEMS) as $problem) {
            $lines[] = htmlspecialchars(self::text($problem), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if (count($problems) > self::SHOWN_PROBLEMS) {
            $lines[] = Text::plural('COM_SFPAGEBUILDER_N_MORE_PROBLEMS', count($problems) - self::SHOWN_PROBLEMS);
        }

        return implode('<br>', $lines);
    }

    private static function text(Problem $problem): string
    {
        return Text::_('COM_SFPAGEBUILDER_PROBLEM_' . strtoupper($problem->code)) . " [$problem]";
    }
}
