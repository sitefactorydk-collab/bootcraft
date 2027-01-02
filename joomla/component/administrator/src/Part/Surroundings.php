<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Part;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Uri\Uri;
use Sitefactory\Bootcraft\Site\Service\SiteAddress;

defined('_JEXEC') or die;

/**
 * The page that the editor shows around a header or footer. It is a real page of the website, with an empty place where
 * visitors see the header or footer.
 *
 * The address has a key, so that nobody else can ask for such pages.
 */
final class Surroundings
{
    private const ID = 'bootcraft_place';

    private const KEY = 'bootcraft_key';

    public function __construct(private readonly CMSApplicationInterface $app)
    {
    }

    /**
     * @param   object  $part  With "id", "language", "assignment", and "menu_items" as a list.
     *
     * @return  string|null  Null if the website has no page for it.
     */
    public function address(object $part): ?string
    {
        $language = $this->language($part);
        $item     = $this->menuItem($part, $language);

        if ($item === null) {
            return null;
        }

        // Without one, Joomla would redirect to the language of the browser.
        $in      = $language === '*' ? '' : '&lang=' . ($item->language === '*' ? $language : $item->language);
        $address = new Uri(SiteAddress::of("index.php?Itemid=$item->id$in"));
        $address->setVar(self::ID, (string) $part->id);
        $address->setVar(self::KEY, $this->key((int) $part->id));

        return $address->toString();
    }

    /**
     * The header or footer whose place this request asks for, or 0.
     */
    public function requested(): int
    {
        $input = $this->app->getInput();
        $id    = $input->get->getInt(self::ID, 0);

        return $id > 0 && hash_equals($this->key($id), $input->get->getCmd(self::KEY, '')) ? $id : 0;
    }

    /**
     * The home page if the header or footer is there, or else the first page where it is.
     */
    private function menuItem(object $part, string $language): ?object
    {
        /** @var AbstractMenu $menu */
        $menu     = $this->app->getMenu('site');
        $levels   = Access::getAuthorisedViewLevels(0);
        $all      = array_filter($menu->getMenu(), fn (object $item): bool => $item->type === 'component'
            // The editor asks as a guest.
            && in_array((int) $item->access, $levels, true)
            && $this->isShownOn($part, $item));
        $isHome   = static fn (object $item): bool => (int) $item->home === 1;
        $isOwn    = static fn (object $item): bool => $item->language === $language;
        $matches  = [
            static fn (object $item): bool => $isHome($item) && $isOwn($item),
            $isHome,
            $isOwn,
            static fn (): bool => true,
        ];

        foreach ($matches as $match) {
            foreach ($all as $item) {
                if ($match($item)) {
                    return $item;
                }
            }
        }

        return null;
    }

    /**
     * The language of the page, or "*" on a website that does not separate languages.
     */
    private function language(object $part): string
    {
        return match (true) {
            !Multilanguage::isEnabled() => '*',
            $part->language === '*'     => (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB'),
            default                     => $part->language,
        };
    }

    private function isShownOn(object $part, object $item): bool
    {
        $isListed   = in_array((int) $item->id, $part->menu_items, true);
        $isForAll   = $part->language === '*' || !Multilanguage::isEnabled();
        $isLanguage = in_array($item->language, ['*', $part->language], true);

        if (!$isForAll && !$isLanguage) {
            return false;
        }

        return match ($part->assignment) {
            PartRules::SELECTED => $isListed,
            PartRules::EXCEPT   => !$isListed,
            default             => true,
        };
    }

    private function key(int $id): string
    {
        return hash_hmac('sha256', "bootcraft-place-$id", (string) $this->app->get('secret'));
    }
}
