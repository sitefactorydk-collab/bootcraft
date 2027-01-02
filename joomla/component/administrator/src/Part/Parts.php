<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Part;

use Joomla\CMS\Application\SiteApplication;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Sitefactory\Bootcraft\Administrator\Module\Layouts;
use stdClass;

defined('_JEXEC') or die;

/**
 * Headers and footers in the database, and how they get into the positions of the template.
 */
final class Parts
{
    public const TABLE = '#__bootcraft_parts';

    public const HEADER = 'header';

    public const FOOTER = 'footer';

    public const KINDS = [self::HEADER, self::FOOTER];

    /** For templates that are made for it. Other positions can be used, too. */
    public const POSITIONS = [self::HEADER => 'bootcraft-header', self::FOOTER => 'bootcraft-footer'];

    public const NOT_STICKY = 'never';

    /** Whether a header stays at the top: never, always, or only on large screens. */
    public const STICKY = [self::NOT_STICKY, 'always', 'large'];

    /** Where the module finds the part. */
    private const PROPERTY = 'bootcraftPart';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * The header and the footer of the page that the visitor sees, with their content. One without any content is left
     * out. So an empty header for some menu items hides the header there.
     *
     * @return  list<object>
     */
    public function onPage(SiteApplication $app): array
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'title', 'kind', 'position', 'language', 'assignment', 'menu_items']))
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('published') . ' = 1');
        $parts = $this->db->setQuery($query)->loadObjectList();
        $place = (new Surroundings($app))->requested();

        if ($parts === [] && $place === 0) {
            return [];
        }

        $chosen = PartRules::choose(
            $parts,
            // As Joomla does for modules.
            $app->getInput()->getInt('Itemid', 0),
            $app->getLanguageFilter() ? $app->getLanguage()->getTag() : null
        );
        $shown  = [];

        // For the editor: an empty place, also if the part is not published. The other kind is there as usual.
        if ($place > 0 && ($row = $this->row($place)) !== null) {
            $chosen[$row->kind] = null;
            $row->isPlace       = true;
            $shown[]            = $row;
        }

        foreach (array_filter($chosen) as $part) {
            $row           = $this->row((int) $part->id);
            $part->content = (string) $row?->content;
            $part->sticky  = $part->kind === self::HEADER ? $row->sticky ?? self::NOT_STICKY : self::NOT_STICKY;

            if ($part->position !== '' && (json_decode($part->content)->root ?? []) !== []) {
                $shown[] = $part;
            }
        }

        return $shown;
    }

    /**
     * A part in the form that Joomla has for modules. It is not in the database, so its number is 0.
     */
    public static function asModule(object $part): stdClass
    {
        return (object) [
            'id'            => 0,
            'title'         => $part->title,
            'module'        => Layouts::MODULE,
            'name'          => substr(Layouts::MODULE, 4),
            'position'      => strtolower($part->position),
            'content'       => '',
            'showtitle'     => 0,
            'control'       => '',
            // Some positions put a frame around every module. This leaves it out.
            'params'        => '{"style":"System-none"}',
            'menuid'        => 0,
            'style'         => null,
            'custom_data'   => '',
            self::PROPERTY  => $part,
        ];
    }

    /**
     * The part in a module that asModule() has made, or null if it is one from the database.
     */
    public static function inModule(object $module): ?object
    {
        return $module->{self::PROPERTY} ?? null;
    }

    /**
     * Without naming the columns: if an update could not add a new one, the header must not disappear.
     */
    private function row(int $id): ?object
    {
        $query = $this->db->createQuery()
            ->select('*')
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $this->db->setQuery($query)->loadObject();
    }
}
