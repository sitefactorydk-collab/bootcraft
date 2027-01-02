<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Element;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Sitefactory\Bootcraft\Elements\CustomElement;
use Sitefactory\Bootcraft\Elements\InvalidDefinition;
use Sitefactory\Bootcraft\Mcp\ElementRecord;
use Sitefactory\Bootcraft\Mcp\ElementStore;
use Sitefactory\Bootcraft\Mcp\Refused;

defined('_JEXEC') or die;

/**
 * The elements that were made on this website, as one user may use them. AI apps and the administration both come
 * through here, so the permissions are checked in one place.
 */
final class ElementRepository implements ElementStore
{
    public const CREATE = 'element.create';

    public const APPROVE = 'element.approve';

    /** JavaScript that nobody has approved yet needs this from whoever saves it, and from whoever approves it. */
    public const CODE = 'custom.code';

    private const TABLE = '#__bootcraft_elements';

    public function __construct(private readonly DatabaseInterface $db, private readonly User $user)
    {
    }

    /**
     * What pages use, for everybody. The first thing to be made comes first.
     *
     * @return array<string, string> Type => the element as JSON.
     */
    public static function approved(DatabaseInterface $db): array
    {
        $query = $db->createQuery()
            ->select($db->quoteName(['type', 'approved']))
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('approved') . ' IS NOT NULL')
            ->order($db->quoteName('id'));

        return $db->setQuery($query)->loadAssocList('type', 'approved') ?: [];
    }

    /**
     * Whether the user may see these elements at all.
     */
    public static function admits(User $user): bool
    {
        return $user->authorise(self::CREATE, 'com_bootcraft')
            || $user->authorise(self::APPROVE, 'com_bootcraft');
    }

    public function may(string $action): bool
    {
        return (bool) $this->user->authorise($action, 'com_bootcraft');
    }

    public function all(): array
    {
        $records = [];

        foreach ($this->rows() as $row) {
            try {
                $records[] = $this->record($row);
            } catch (InvalidDefinition) {
                // damaged() lists it.
            }
        }

        return $records;
    }

    /**
     * Elements that cannot be read, for example because the rules have become stricter in a new version.
     *
     * @return array<string, array{string, string}> Type => what is wrong, not escaped, and the revision.
     */
    public function damaged(): array
    {
        $damaged = [];

        foreach ($this->rows() as $row) {
            try {
                $this->record($row);
            } catch (InvalidDefinition $e) {
                $damaged[$row->type] = [$e->getMessage(), $row->revision];
            }
        }

        return $damaged;
    }

    public function get(string $type): ?ElementRecord
    {
        $row = $this->rows($type)[0] ?? null;

        try {
            return $row === null ? null : $this->record($row);
        } catch (InvalidDefinition $e) {
            throw new Refused(Text::sprintf('COM_BOOTCRAFT_ELEMENT_PROBLEM', $type, $e->getMessage()));
        }
    }

    public function saveDraft(CustomElement $element, ?string $revision): ElementRecord
    {
        $this->need(self::CREATE);

        $type   = $element->definition->type;
        $record = $this->get($type);

        if ($record?->revision() !== $revision) {
            throw new Refused(Text::_('COM_BOOTCRAFT_ELEMENT_ERROR_CHANGED'));
        }

        if (ElementRecord::hasNewScript($element, $record?->approved)) {
            $this->need(self::CODE);
        }

        try {
            $record?->approved === null || $element->checkFollows($record->approved);
        } catch (InvalidDefinition $e) {
            throw new Refused(Text::sprintf('COM_BOOTCRAFT_ELEMENT_ERROR_INVALID', $e->getMessage()));
        }

        $this->write($type, $record, $record?->approved, $element);

        return $this->get($type) ?? throw new Refused(Text::_('COM_BOOTCRAFT_ELEMENT_ERROR_CHANGED'));
    }

    public function removeDraft(string $type, string $revision): void
    {
        $this->need(self::CREATE);

        $record = $this->unchanged($type, $revision);

        if ($record->draft === null) {
            throw new Refused(Text::_('COM_BOOTCRAFT_ELEMENT_ERROR_NO_DRAFT'));
        }

        if ($record->approved === null) {
            $this->remove($type);
        } else {
            $this->write($type, $record, $record->approved, null);
        }
    }

    /**
     * From now on, pages use the draft.
     *
     * @param string $revision Of what the user has seen, so that nobody approves something else.
     *
     * @throws Refused
     */
    public function approve(string $type, string $revision): void
    {
        $this->need(self::APPROVE);

        $record = $this->unchanged($type, $revision);

        if ($record->draft === null) {
            throw new Refused(Text::_('COM_BOOTCRAFT_ELEMENT_ERROR_NO_DRAFT'));
        }

        if (ElementRecord::hasNewScript($record->draft, $record->approved)) {
            $this->need(self::CODE);
        }

        $this->write($type, $record, $record->draft, null, true);
    }

    /**
     * Deletes an element for good. Pages keep its content, but do not show it any more.
     *
     * @throws Refused
     */
    public function delete(string $type, string $revision): void
    {
        $this->need(self::APPROVE);

        // Also for damaged elements, so without reading them.
        if (($this->rows($type)[0]->revision ?? null) !== $revision) {
            throw new Refused(Text::_('COM_BOOTCRAFT_ELEMENT_ERROR_CHANGED'));
        }

        $this->remove($type);
    }

    /**
     * @throws Refused
     */
    private function need(string $action): void
    {
        if (!$this->may($action)) {
            throw new Refused(Text::_(match ($action) {
                self::CREATE  => 'COM_BOOTCRAFT_ELEMENT_ERROR_MAY_NOT_CREATE',
                self::APPROVE => 'COM_BOOTCRAFT_ELEMENT_ERROR_MAY_NOT_APPROVE',
                self::CODE    => 'COM_BOOTCRAFT_ELEMENT_ERROR_MAY_NOT_USE_CODE',
            }));
        }
    }

    /**
     * @throws Refused
     */
    private function unchanged(string $type, string $revision): ElementRecord
    {
        $record = $this->get($type);

        if ($record === null || $record->revision() !== $revision) {
            throw new Refused(Text::_('COM_BOOTCRAFT_ELEMENT_ERROR_CHANGED'));
        }

        return $record;
    }

    /**
     * @return object[]
     */
    private function rows(?string $type = null): array
    {
        if (!self::admits($this->user)) {
            throw new Refused(Text::_('COM_BOOTCRAFT_ELEMENTS_NOT_ALLOWED'));
        }

        $db    = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName(['type', 'approved', 'draft', 'revision', 'modified']))
            ->from($db->quoteName(self::TABLE))
            ->order($db->quoteName('type'));

        if ($type !== null) {
            $query->where($db->quoteName('type') . ' = :type')->bind(':type', $type);
        }

        return $db->setQuery($query)->loadObjectList();
    }

    private function record(object $row): ElementRecord
    {
        return new ElementRecord(
            $row->type,
            $row->approved === null ? null : CustomElement::fromJson($row->approved),
            $row->draft === null ? null : CustomElement::fromJson($row->draft),
            Factory::getDate($row->modified)->toISO8601(),
            $this->pages($row->type),
            self::reviewUrl($row->type)
        );
    }

    public static function reviewUrl(string $type): string
    {
        return Uri::root() . 'administrator/index.php?option=com_bootcraft&view=element&name=' . self::name($type);
    }

    /**
     * The type without "custom/".
     */
    public static function name(string $type): string
    {
        return substr($type, strlen(CustomElement::VENDOR) + 1);
    }

    /**
     * How many pages, articles, modules, headers and footers use the element.
     */
    private function pages(string $type): int
    {
        $db    = $this->db;
        $text  = "%\"type\":\"$type\"%";
        $count = 0;

        foreach (['pages', 'articles', 'modules', 'parts'] as $table) {
            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName("#__bootcraft_$table"))
                ->where($db->quoteName('content') . ' LIKE :text')
                ->bind(':text', $text);
            $count += (int) $db->setQuery($query)->loadResult();
        }

        return $count;
    }

    /**
     * @param ElementRecord|null $before The row must still be like this. Somebody could save at the same moment.
     */
    private function write(
        string $type,
        ?ElementRecord $before,
        ?CustomElement $approved,
        ?CustomElement $draft,
        bool $isApproval = false
    ): void {
        $db     = $this->db;
        $now    = Factory::getDate()->toSql();
        $userId = (int) $this->user->id;
        $after  = new ElementRecord($type, $approved, $draft, $now, 0, '');
        $row    = [
            'approved' => $approved?->toJson(), 'draft' => $draft?->toJson(), 'revision' => $after->revision(),
            'modified' => $now, 'modified_by' => $userId,
        ] + ($isApproval ? ['approved_time' => $now, 'approved_by' => $userId] : []);

        if ($before === null) {
            $row = (object) ($row + ['type' => $type, 'created' => $now, 'created_by' => $userId]);
            $db->insertObject(self::TABLE, $row);

            return;
        }

        $old   = $before->revision();
        $query = $db->createQuery()
            ->update($db->quoteName(self::TABLE))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('revision') . ' = :old')
            ->bind(':type', $type)
            ->bind(':old', $old);

        foreach (array_keys($row) as $column) {
            $kind = match (true) {
                $row[$column] === null => ParameterType::NULL,
                is_int($row[$column])  => ParameterType::INTEGER,
                default                => ParameterType::STRING,
            };
            $query->set($db->quoteName($column) . " = :$column")->bind(":$column", $row[$column], $kind);
        }

        $db->setQuery($query)->execute();

        if ($db->getAffectedRows() !== 1) {
            throw new Refused(Text::_('COM_BOOTCRAFT_ELEMENT_ERROR_CHANGED'));
        }
    }

    private function remove(string $type): void
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->delete($db->quoteName(self::TABLE))
            ->where($db->quoteName('type') . ' = :type')
            ->bind(':type', $type);
        $db->setQuery($query)->execute();
    }
}
