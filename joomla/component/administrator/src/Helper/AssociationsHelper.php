<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Helper;

use Joomla\CMS\Association\AssociationExtensionHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;
use Sitefactory\Bootcraft\Administrator\Model\PageModel;
use Sitefactory\Bootcraft\Site\Helper\RouteHelper;

defined('_JEXEC') or die;

/**
 * Tells Joomla which pages are translations of each other. Joomla uses it for the language switcher, for the links to
 * other languages that search engines read, and for its own screen "Multilingual Associations".
 */
class AssociationsHelper extends AssociationExtensionHelper
{
    /** Joomla's screen only finds associations with this name. */
    public const CONTEXT = 'com_bootcraft.item';

    private const TABLE = '#__bootcraft_pages';

    private const PAGE = 'page';

    /**
     * @var string
     */
    protected $extension = 'com_bootcraft';

    /**
     * @var string[]
     */
    protected $itemTypes = [self::PAGE];

    /**
     * @var bool
     */
    protected $associationsSupport = true;

    /**
     * The addresses of the translations that the visitor may see.
     *
     * @param   int          $id    The page. By default, the one in the address.
     * @param   string|null  $view  The view. By default, the one in the address.
     *
     * @return  array<string, string>  Language => address.
     */
    public function getAssociationsForItem($id = 0, $view = null): array
    {
        $app  = Factory::getApplication();
        $view = $view ?? $app->getInput()->getCmd('view');
        $id   = (int) ($id ?: $app->getInput()->getInt('id', 0));

        if ($view !== self::PAGE || $id < 1) {
            return [];
        }

        $db     = Factory::getContainer()->get(DatabaseInterface::class);
        $now    = $db->quote(Factory::getDate()->toSql());
        $levels = implode(',', array_map('intval', $app->getIdentity()->getAuthorisedViewLevels()));
        $found  = Associations::getAssociations($this->extension, self::TABLE, self::CONTEXT, $id, 'id', 'alias', '', [
            "c2.access IN ($levels)",
            'c2.published = 1',
            "(c2.publish_up IS NULL OR c2.publish_up <= $now)",
            "(c2.publish_down IS NULL OR c2.publish_down > $now)",
        ]);

        return array_map(
            static fn (object $page): string => RouteHelper::getPageRoute($page->id, $page->language),
            $found
        );
    }

    /**
     * The translations of several pages, whether they are published or not.
     *
     * @param   int[]  $ids  The pages.
     *
     * @return  array<int, array<string, int>>  Page => language => id of the translation.
     */
    public static function ofPages(array $ids): array
    {
        if ($ids === [] || !Associations::isEnabled()) {
            return [];
        }

        // Joomla 5.4 can only look for one page at a time.
        $db      = Factory::getContainer()->get(DatabaseInterface::class);
        $context = self::CONTEXT;
        $query   = $db->createQuery()
            ->select($db->quoteName(['a.id', 'p.id', 'p.language'], ['page', 'translation', 'language']))
            ->from($db->quoteName('#__associations', 'a'))
            ->join('INNER', $db->quoteName('#__associations', 'b'), $db->quoteName('b.key') . ' = '
                . $db->quoteName('a.key') . ' AND ' . $db->quoteName('b.context') . ' = '
                . $db->quoteName('a.context') . ' AND ' . $db->quoteName('b.id') . ' != ' . $db->quoteName('a.id'))
            ->join('INNER', $db->quoteName(self::TABLE, 'p'), $db->quoteName('p.id') . ' = ' . $db->quoteName('b.id'))
            ->where($db->quoteName('a.context') . ' = :context')
            ->whereIn($db->quoteName('a.id'), $ids)
            ->order($db->quoteName('p.language'))
            ->bind(':context', $context);
        $found = [];

        foreach ($db->setQuery($query)->loadObjectList() as $row) {
            $found[(int) $row->page][$row->language] = (int) $row->translation;
        }

        return $found;
    }

    /**
     * @param   string  $typeName  The kind of item.
     * @param   int     $id        The page.
     */
    public function getAssociations($typeName, $id): array
    {
        $context = self::CONTEXT;

        return Associations::getAssociations($this->extension, self::TABLE, $context, (int) $id, 'id', 'alias', '');
    }

    /**
     * @param   string  $typeName  The kind of item.
     * @param   int     $id        The page.
     */
    public function getItem($typeName, $id): ?Table
    {
        if ($typeName !== self::PAGE || empty($id)) {
            return null;
        }

        $table = Factory::getApplication()->bootComponent('com_bootcraft')->getMVCFactory()
            ->createTable('Page', 'Administrator');

        return $table->load((int) $id) ? $table : null;
    }

    /**
     * @param   string  $typeName  The kind of item.
     */
    public function getType($typeName = ''): array
    {
        $isPage = $typeName === self::PAGE;

        return [
            // Joomla's screen sorts by "ordering" and fails without it. Pages have no order of their own.
            'fields'  => array_merge(
                $this->getFieldsTemplate(),
                ['state' => 'a.published', 'ordering' => 'a.id', 'catid' => '']
            ),
            'support' => array_merge($this->getSupportTemplate(), $isPage
                ? ['state' => true, 'acl' => true, 'checkout' => true, 'save2copy' => true]
                : []),
            'tables'  => $isPage ? ['a' => self::TABLE] : [],
            'joins'   => [],
            'title'   => $isPage ? self::PAGE : '',
        ];
    }

    /**
     * Joomla's screen asks this. Pages have permissions of their own.
     *
     * @param   string  $typeName  The kind of item.
     * @param   int     $id        The page.
     */
    public function allowEdit($typeName, $id): bool
    {
        /** @var PageModel $model */
        $model = Factory::getApplication()->bootComponent('com_bootcraft')->getMVCFactory()
            ->createModel('Page', 'Administrator', ['ignore_request' => true]);

        return $model->canEdit((int) $id);
    }
}
