<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Plugin\Finder\Extension;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Finder as FinderEvent;
use Joomla\CMS\Log\Log;
use Joomla\Component\Finder\Administrator\Indexer\Adapter;
use Joomla\Component\Finder\Administrator\Indexer\Helper;
use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Component\Finder\Administrator\Indexer\Result;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\QueryInterface;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Site\Helper\RouteHelper;
use Throwable;

defined('_JEXEC') or die;

/**
 * Lets visitors find our pages with Joomla's Smart Search. Articles and their layouts are found already, because Joomla
 * indexes their text, which is a readable copy of the layout. Pages get the same kind of copy here.
 *
 * Joomla decides who finds what: it knows the status, the access level, the language and the dates of every page.
 */
final class Bootcraft extends Adapter implements SubscriberInterface
{
    use DatabaseAwareTrait;

    private const PAGE = 'com_bootcraft.page';

    /**
     * @var string  The name of this plugin, in any case.
     */
    protected $context = 'Bootcraft';

    /**
     * @var string
     */
    protected $extension = 'com_bootcraft';

    /**
     * @var string
     */
    protected $layout = 'page';

    /**
     * @var string
     */
    protected $type_title = 'Page';

    /**
     * @var string
     */
    protected $table = '#__bootcraft_pages';

    /**
     * @var string
     */
    protected $state_field = 'published';

    /**
     * @var bool
     */
    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return array_merge(parent::getSubscribedEvents(), [
            'onFinderAfterSave'   => 'afterSave',
            'onFinderChangeState' => 'changeState',
            'onFinderAfterDelete' => 'afterDelete',
        ]);
    }

    public function afterSave(FinderEvent\AfterSaveEvent $event): void
    {
        if ($event->getContext() !== self::PAGE) {
            return;
        }

        $page = $event->getItem();

        try {
            if (str_starts_with((string) $page->robots, 'noindex')) {
                $this->remove((int) $page->id);
            } else {
                $this->reindex((int) $page->id);
            }
        } catch (Throwable $e) {
            // The page is saved, and that is what counts.
            Log::add("Page $page->id is not in Smart Search: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');
        }
    }

    /**
     * From the list of pages. It also hears about this plugin itself being switched off.
     */
    public function changeState(FinderEvent\AfterChangeStateEvent $event): void
    {
        if ($event->getContext() === self::PAGE) {
            $this->itemStateChange($event->getPks(), $event->getValue());
        } elseif ($event->getContext() === 'com_plugins.plugin' && $event->getValue() === 0) {
            $this->pluginDisable($event->getPks());
        }
    }

    public function afterDelete(FinderEvent\AfterDeleteEvent $event): void
    {
        if ($event->getContext() === self::PAGE) {
            $this->remove((int) $event->getItem()->id);
        }
    }

    protected function setup(): bool
    {
        return ComponentHelper::isEnabled($this->extension);
    }

    protected function index(Result $item): void
    {
        // Nothing was found, because the page is gone.
        if (!$this->setup() || empty($item->id)) {
            return;
        }

        $item->setLanguage();
        $item->context = self::PAGE;

        /** @var BootcraftComponent $component */
        $component = $this->getApplication()->bootComponent($this->extension);

        try {
            $copy = $component->getReadableCopy($component->getPageReader()->readStored((string) $item->content));
        } catch (Throwable $e) {
            // One damaged page must not stop the index of the whole website.
            Log::add("Page $item->id is not in Smart Search: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');
            $this->remove((int) $item->id);

            return;
        }

        $item->summary = $copy['intro'];
        $item->body    = $copy['rest'];
        // Joomla would keep it together with the text.
        unset($item->content);

        $item->params   = new Registry();
        $item->metadata = new Registry();
        $item->url      = $this->getUrl($item->id, $this->extension, $this->layout);
        $item->route    = RouteHelper::getPageRoute("$item->id:$item->alias", (string) $item->language);
        $item->state    = $this->translateState($item->state);

        $item->addInstruction(Indexer::META_CONTEXT, 'metadesc');
        $item->addTaxonomy('Type', $this->type_title);
        $item->addTaxonomy('Language', $item->language);

        Helper::getContentExtras($item);
        $this->indexer->index($item);
    }

    /**
     * @param   mixed  $query  A query to use instead.
     */
    protected function getListQuery($query = null): QueryInterface
    {
        if ($query instanceof QueryInterface) {
            return $query;
        }

        $db = $this->getDatabase();

        return $db->createQuery()
            ->select([
                'a.id', 'a.title', 'a.alias', 'a.content', 'a.metadesc', 'a.access', 'a.language', 'a.modified',
                'a.published AS state', 'a.created AS start_date', 'a.publish_up AS publish_start_date',
                'a.publish_down AS publish_end_date',
            ])
            ->from($db->quoteName($this->table, 'a'))
            ->where($db->quoteName('a.robots') . ' NOT LIKE ' . $db->quote('noindex%'));
    }

    /**
     * Pages have no categories, and Joomla expects their columns.
     */
    protected function getStateQuery(): QueryInterface
    {
        $db = $this->getDatabase();

        return $db->createQuery()
            ->select(['a.id', 'a.published AS state', 'NULL AS cat_state', 'a.access', 'a.access AS cat_access'])
            ->from($db->quoteName($this->table, 'a'));
    }
}
