<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Site\Service;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Sitefactory\Bootcraft\Renderer\MenuEntry;
use Sitefactory\Bootcraft\Renderer\Navigation;

defined('_JEXEC') or die;

/**
 * Joomla's menus. Like the menu module, it leaves out what the user may not open, what is in other languages, and what
 * the settings of a menu item hide.
 *
 * The editor is in the administration, where nothing is the current page.
 */
final class SiteNavigation implements Navigation
{
    private readonly AbstractMenu $menu;

    private readonly bool $isOnSite;

    /**
     * @param   string  $language  Only for the editor: the language of what is edited, or "*".
     */
    public function __construct(private readonly CMSApplicationInterface $app, private readonly string $language = '*')
    {
        $this->menu     = $app->getMenu('site');
        $this->isOnSite = $app->isClient('site');
    }

    public function menu(string $name): array
    {
        $levels   = $this->app->getIdentity()?->getAuthorisedViewLevels() ?? [1];
        $language = $this->language();
        $children = [];

        foreach ($this->items('menutype', $name) as $item) {
            if (
                in_array((int) $item->access, $levels, true)
                && ($language === null || in_array($item->language, ['*', $language], true))
                && $item->getParams()->get('menu_show', 1)
            ) {
                $children[(int) $item->parent_id][] = $item;
            }
        }

        // An entry below one that is left out is not reached from here, so it is left out, too.
        return $this->entries($children, 1);
    }

    public function home(): string
    {
        $language = $this->language();
        $item     = null;

        foreach ($this->items('home', '1') as $candidate) {
            if ($candidate->language === $language || ($item === null && $candidate->language === '*')) {
                $item = $candidate;
            }
        }

        return $item === null ? Route::link('site', 'index.php', false) : $this->address($item);
    }

    /**
     * For the editor.
     *
     * @return  array{home: string, menus: list<array<string, mixed>>}
     */
    public function describe(): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName(['menutype', 'title']))
            ->from($db->quoteName('#__menu_types'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->order($db->quoteName(['title', 'id']));

        return [
            'home'  => $this->home(),
            'menus' => array_map(fn (object $menu): array => [
                'name'    => $menu->menutype,
                'title'   => $menu->title,
                'entries' => array_map(
                    static fn (MenuEntry $entry): array => $entry->toArray(),
                    $this->menu($menu->menutype)
                ),
            ], $db->setQuery($query)->loadObjectList()),
        ];
    }

    /**
     * All menu items with this value. On the website, Joomla would choose the language and the access level by itself.
     * In the administration it does not, so both are checked here.
     *
     * @return  MenuItem[]
     */
    private function items(string $attribute, string $value): array
    {
        return $this->isOnSite
            ? $this->menu->getItems([$attribute, 'language', 'access'], [$value, null, null])
            : $this->menu->getItems($attribute, $value);
    }

    /**
     * @param   array<int, MenuItem[]>  $children  Menu item => what is directly below it.
     *
     * @return  list<MenuEntry>
     */
    private function entries(array $children, int $parent): array
    {
        $active = $this->isOnSite ? $this->menu->getActive() : null;

        return array_map(fn (object $item): MenuEntry => new MenuEntry(
            (string) $item->title,
            $this->address($item),
            $active !== null && $this->target($item) === (int) $active->id && $this->isPageOf($active),
            $active !== null && $this->target($item) === (int) $active->id,
            (int) $item->browserNav > 0,
            $this->entries($children, (int) $item->id)
        ), $children[$parent] ?? []);
    }

    /**
     * The menu item itself, or for an alias the one that it stands for.
     */
    private function target(object $item): int
    {
        return (int) ($item->type === 'alias' ? $item->getParams()->get('aliasoptions') : $item->id);
    }

    /**
     * Whether the visitor sees the page of the menu item, and not one below it, such as an article of its category.
     */
    private function isPageOf(object $item): bool
    {
        $input = $this->app->getInput();

        foreach ($item->query as $name => $value) {
            if ($input->get($name, null, 'raw') != $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * Empty for headings and separators, and for the usual way to make an entry that leads nowhere.
     */
    private function address(object $item): string
    {
        $link = (string) $item->link;
        $url  = match ($item->type) {
            'heading', 'separator' => '',
            'alias'                => 'index.php?Itemid=' . (int) $item->getParams()->get('aliasoptions'),
            'url'                  => str_starts_with($link, 'index.php?') && !str_contains($link, 'Itemid=')
                ? "$link&Itemid=$item->id"
                : $link,
            default                => "index.php?Itemid=$item->id",
        };

        if ($url === '' || $url === '#') {
            return '';
        }

        $target = $item->type === 'alias' ? $this->menu->getItem((int) $item->getParams()->get('aliasoptions')) : $item;

        // The administration has a language of its own, and Joomla would use that one.
        if (($target->language ?? '*') !== '*' && str_starts_with($url, 'index.php?') && Multilanguage::isEnabled()) {
            $url .= "&lang=$target->language";
        }

        return Route::link('site', $url, false, (int) $item->getParams()->get('secure', Route::TLS_IGNORE));
    }

    /**
     * The language whose menu items are shown, or null for all.
     */
    private function language(): ?string
    {
        if (!Multilanguage::isEnabled()) {
            return null;
        }

        if ($this->isOnSite) {
            return $this->app->getLanguage()->getTag();
        }

        return $this->language === '*'
            ? (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB')
            : $this->language;
    }
}
