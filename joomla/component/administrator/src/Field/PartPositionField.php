<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Field;

use Joomla\CMS\Form\Field\GroupedlistField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Component\Templates\Administrator\Helper\TemplatesHelper;
use Sitefactory\Bootcraft\Administrator\Part\Parts;

defined('_JEXEC') or die;

/**
 * The positions of the templates of the website. The one in use comes first, and a new header or footer begins with a
 * position that usually fits.
 */
class PartPositionField extends GroupedlistField
{
    /** Common names, the best one first. */
    private const USUAL = [
        Parts::HEADER => ['bootcraft-header', 'topbar', 'header', 'top-bar', 'top', 'position-0'],
        Parts::FOOTER => ['bootcraft-footer', 'footer', 'bottom', 'debug'],
    ];

    /**
     * @var string
     */
    protected $type = 'PartPosition';

    /**
     * @var string
     */
    protected $layout = 'joomla.form.field.groupedlist-fancy-select';

    protected function getInput(): string
    {
        $kind = (string) $this->form->getValue('kind');

        if ((string) $this->value === '') {
            $known       = $this->positions()[$this->defaultTemplate()] ?? [];
            $this->value = array_values(array_intersect(self::USUAL[$kind] ?? [], $known))[0] ?? '';
        }

        return parent::getInput();
    }

    /**
     * @return  array<string, object[]>
     */
    protected function getGroups(): array
    {
        $own    = Parts::POSITIONS[(string) $this->form->getValue('kind')] ?? null;
        $option = static fn (string $name): object => HTMLHelper::_('select.option', $name, $name);
        $groups = [[HTMLHelper::_('select.option', '', Text::_('COM_BOOTCRAFT_PARTS_POSITION_SELECT'))]];
        $all    = [];

        foreach ($this->positions() as $template => $positions) {
            $groups[$template] = array_map($option, $positions);
            array_push($all, ...$positions);
        }

        $others = $own === null || in_array($own, $all, true) ? [] : [$own];

        // A template may have been removed since then.
        if ((string) $this->value !== '' && !in_array((string) $this->value, [...$all, ...$others], true)) {
            $others[] = (string) $this->value;
        }

        if ($others !== []) {
            $groups[Text::_('COM_BOOTCRAFT_PARTS_POSITION_OTHERS')] = array_map($option, $others);
        }

        return $groups;
    }

    /**
     * @return  array<string, list<string>>  Template => its positions. The default template comes first.
     */
    private function positions(): array
    {
        $db        = $this->getDatabase();
        $query     = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('template'))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->order($db->quoteName('template'));
        $default   = $this->defaultTemplate();
        $positions = [];

        foreach (array_unique([$default, ...$db->setQuery($query)->loadColumn()]) as $template) {
            $names = array_filter(array_map('strval', TemplatesHelper::getPositions(0, $template) ?: []));

            if ($names !== []) {
                $positions[$template] = array_values(array_unique($names));
            }
        }

        return $positions;
    }

    private function defaultTemplate(): string
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('template'))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('home') . ' = ' . $db->quote('1'));

        return (string) $db->setQuery($query)->loadResult();
    }
}
