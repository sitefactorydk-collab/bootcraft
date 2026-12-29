<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Site\Service;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Categories\CategoryFactoryInterface;
use Joomla\CMS\Component\Router\RouterView;
use Joomla\CMS\Component\Router\RouterViewConfiguration;
use Joomla\CMS\Component\Router\Rules\MenuRules;
use Joomla\CMS\Component\Router\Rules\NomenuRules;
use Joomla\CMS\Component\Router\Rules\StandardRules;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

defined('_JEXEC') or die;

/**
 * Readable addresses. A page with a menu item has the address of that menu item, and any other page has
 * /component/sfpagebuilder/page/5-my-page.
 */
class Router extends RouterView
{
    /**
     * Set explicitly, because Joomla cannot work it out from our namespace.
     *
     * @var string
     */
    protected $name = 'sfpagebuilder';

    /** @var array<int, string> */
    private array $aliases = [];

    /**
     * @param CMSApplicationInterface       $app        The application.
     * @param AbstractMenu                  $menu       Its menu.
     * @param CategoryFactoryInterface|null $categories Not used, but Joomla passes it.
     * @param DatabaseInterface             $db         The database.
     */
    public function __construct(
        CMSApplicationInterface $app,
        AbstractMenu $menu,
        ?CategoryFactoryInterface $categories,
        private readonly DatabaseInterface $db
    ) {
        $this->registerView((new RouterViewConfiguration('page'))->setKey('id'));

        parent::__construct($app, $menu);

        $this->attachRule(new MenuRules($this));
        $this->attachRule(new StandardRules($this));
        $this->attachRule(new NomenuRules($this));
    }

    /**
     * If a page has no menu item, Joomla would use the current menu item or the home page, which gives addresses
     * such as /other-page?view=page&id=5.
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function preprocess($query): array
    {
        $wasGiven = isset($query['Itemid']);
        $query    = parent::preprocess($query);

        if (($query['view'] ?? '') !== 'page' || !isset($query['id'], $query['Itemid'])) {
            return $query;
        }

        $item   = $this->menu->getItem($query['Itemid']);
        $isOurs = $item !== null && $item->component === 'com_sfpagebuilder';

        if ($isOurs ? (int) ($item->query['id'] ?? 0) !== (int) $query['id'] : !$wasGiven) {
            unset($query['Itemid']);
        }

        return $query;
    }

    /**
     * @param string               $id    "5" or "5:my-page".
     * @param array<string, mixed> $query
     *
     * @return array<int, string>
     */
    public function getPageSegment($id, $query): array
    {
        $number = (int) $id;

        if (!str_contains((string) $id, ':')) {
            $alias = $this->aliases[$number] ??= $this->loadAlias($number);
            $id    = $alias === '' ? (string) $number : "$number:$alias";
        }

        return [$number => $id];
    }

    /**
     * @param string               $segment "5-my-page"
     * @param array<string, mixed> $query
     */
    public function getPageId($segment, $query): int
    {
        return (int) $segment;
    }

    private function loadAlias(int $id): string
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('alias'))
            ->from($this->db->quoteName('#__sfpagebuilder_pages'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return (string) $this->db->setQuery($query)->loadResult();
    }
}
