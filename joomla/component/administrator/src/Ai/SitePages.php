<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Ai;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Sitefactory\SFPageBuilder\Administrator\Controller\PageController;
use Sitefactory\SFPageBuilder\Administrator\Model\PageModel;
use Sitefactory\SFPageBuilder\Administrator\Model\PagesModel;
use Sitefactory\SFPageBuilder\Mcp\PageRecord;
use Sitefactory\SFPageBuilder\Mcp\PageStore;
use Sitefactory\SFPageBuilder\Mcp\Refused;
use Sitefactory\SFPageBuilder\Site\Helper\RouteHelper;

defined('_JEXEC') or die;

/**
 * The pages for AI apps. It uses the same models as the administration, so the same rules apply.
 */
final class SitePages implements PageStore
{
    private const COLUMNS = ['title' => 'title', 'alias' => 'alias', 'description' => 'metadesc'];

    /**
     * @param User $user The user that the app acts for. It must be the current user of the application and of
     *                   the session, too, because parts of Joomla ask for those.
     * @param bool $mayUseHtml Whether the user lets the app use raw HTML. The user needs the permission as well.
     */
    public function __construct(
        private readonly MVCFactoryInterface $factory,
        private readonly User $user,
        private readonly bool $mayUseHtml = false
    ) {
    }

    public function find(string $search, ?string $status, int $limit, int $offset): array
    {
        /** @var PagesModel $model */
        $model = $this->factory->createModel('Pages', 'Administrator', ['ignore_request' => true]);
        $model->setCurrentUser($this->user);
        $model->setUseExceptions(true);
        $model->setState('filter.search', $search);
        $model->setState('filter.published', match ($status) {
            PageRecord::PUBLISHED   => 1,
            PageRecord::UNPUBLISHED => 0,
            default                 => null,
        });
        $model->setState('list.ordering', 'a.modified');
        $model->setState('list.direction', 'DESC');
        $model->setState('list.start', $offset);
        $model->setState('list.limit', $limit);

        // Past the end, Joomla would show the last pages again.
        $total = (int) $model->getTotal();
        $items = $offset < $total ? $model->getItems() : [];

        return ['total' => $total, 'pages' => array_map(static fn (object $item): array => [
            'id'       => (int) $item->id,
            'title'    => (string) $item->title,
            'status'   => self::status((int) $item->published),
            'modified' => Factory::getDate($item->modified)->toISO8601(),
        ], $items)];
    }

    public function get(int $id): PageRecord
    {
        $model = $this->model();
        $page  = $model->getTable();

        // The same answer in both cases, so that nobody can find out which pages exist.
        if (!$page->load($id) || !$model->canEdit($id)) {
            throw new Refused("There is no page with the id $id that this user may edit.");
        }

        $url = RouteHelper::getPageRoute("$id:$page->alias", (string) $page->language);

        return new PageRecord(
            $id,
            (string) $page->title,
            (string) $page->alias,
            (string) $page->metadesc,
            (string) $page->language,
            self::status((int) $page->published),
            (string) $page->content,
            Factory::getDate($page->modified)->toISO8601(),
            (string) Route::link('site', $url, false, Route::TLS_IGNORE, true),
            Uri::root() . 'administrator/' . PageController::getEditorUrl($id),
            $page->checked_out ? $this->nameOf((int) $page->checked_out) : null
        );
    }

    public function create(array $settings, string $content): PageRecord
    {
        if (!$this->user->authorise('core.create', 'com_sfpagebuilder')) {
            throw new Refused('This user may not create pages.');
        }

        $data = $this->validate($settings, [
            'id'        => 0,
            'published' => 0,
            'access'    => (int) Factory::getApplication()->get('access', 1),
            'language'  => $settings['language'] ?? '*',
        ]);

        return $this->get($this->save($data + ['id' => 0, 'published' => 0, 'content' => $content]));
    }

    public function update(int $id, array $settings, ?string $content, string $revision): PageRecord
    {
        $stored = $this->model()->getTable();
        $stored->load($id);
        $page = $this->get($id);

        if ($page->revision() !== $revision) {
            throw new Refused(PageRecord::CHANGED);
        }

        // If somebody saves the page between here and there, PageModel finds out.
        $seen = [
            'seenContent'  => PageModel::contentRevision((string) $stored->content),
            'seenSettings' => PageModel::settingsRevision($stored),
        ];
        $data = $settings === [] ? [] : $this->validate($settings, [
            'id' => $id, 'title' => $page->title, 'alias' => $page->alias, 'language' => $page->language,
        ]);

        // Only what changes, so that everything else stays as it is.
        $data = array_intersect_key($data, array_flip(array_intersect_key(self::COLUMNS, $settings)));

        $data = ['id' => $id] + $seen + $data + ($content === null ? [] : ['content' => $content]);

        return $this->get($this->save($data));
    }

    public function setPublished(int $id, bool $published): PageRecord
    {
        $this->get($id);

        if (!$this->user->authorise('core.edit.state', "com_sfpagebuilder.page.$id")) {
            throw new Refused('This user may not publish or unpublish this page.');
        }

        $model = $this->model();
        $ids   = [$id];

        if (!$model->publish($ids, $published ? 1 : 0)) {
            throw new Refused('The status could not be changed. ' . strip_tags((string) $model->getError()));
        }

        return $this->get($id);
    }

    /**
     * Checks the settings with the form of the administration.
     *
     * @param array<string, string> $settings
     * @param array<string, mixed>  $others   What the form needs besides.
     *
     * @return array<string, mixed>
     */
    private function validate(array $settings, array $others): array
    {
        $data = $others;

        foreach (array_intersect_key(self::COLUMNS, $settings) as $name => $column) {
            $data[$column] = $settings[$name];
        }

        // Joomla only looks here by itself in the administration.
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_sfpagebuilder/forms');

        $model = $this->model();
        $form  = $model->getForm($data, false);
        $valid = $form === false ? false : $model->validate($form, $data);

        if ($valid === false) {
            $reasons = array_map(
                static fn (mixed $error): string => strip_tags((string) $error),
                $model->getErrors()
            );

            throw new Refused('The settings are not valid. ' . implode(' ', $reasons));
        }

        return array_intersect_key($valid, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function save(array $data): int
    {
        $model = $this->model();

        if ($model->save($data)) {
            return (int) $model->getState('page.id');
        }

        if ($model->getConflict() !== null) {
            throw new Refused(PageRecord::CHANGED);
        }

        $problems = array_map(
            static fn (array $problem): string => $problem['message'],
            $model->getProblems()
        );

        throw new Refused($problems === []
            ? 'The page was not saved. ' . strip_tags((string) $model->getError())
            : "The page has mistakes, so nothing was saved. /root/0 is the first section, and so on.\n"
                . implode("\n", $problems));
    }

    private function model(): PageModel
    {
        /** @var PageModel $model */
        $model = $this->factory->createModel('Page', 'Administrator', ['ignore_request' => true]);
        $model->setCurrentUser($this->user);

        if (!$this->mayUseHtml) {
            $model->refuseHtml();
        }

        return $model;
    }

    private function nameOf(int $userId): string
    {
        return (string) Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userId)->name;
    }

    private static function status(int $published): string
    {
        return match ($published) {
            1       => PageRecord::PUBLISHED,
            -2      => PageRecord::TRASHED,
            default => PageRecord::UNPUBLISHED,
        };
    }
}
