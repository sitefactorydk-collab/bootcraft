<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Page;

use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;

defined('_JEXEC') or die;

/**
 * Why a page was not saved: somebody else has saved it in the meantime, or is working on it now.
 */
final class Conflict
{
    /**
     * @param   string  $by      Name of the other person. Empty if the account does not exist any more.
     * @param   string  $date    When that person has saved or opened the page, in ISO 8601.
     * @param   bool    $isOpen  Whether that person is working on it now. Then nobody else can save.
     */
    public function __construct(
        public readonly string $by,
        public readonly string $date,
        public readonly bool $isOpen
    ) {
    }

    /**
     * Somebody else who is working on something now, or null if it is free.
     *
     * @param   object  $row     With "checked_out" and "checked_out_time".
     * @param   int     $userId  Who wants to work on it.
     */
    public static function reservation(object $row, int $userId): ?self
    {
        $other = (int) $row->checked_out;

        return $other === 0 || $other === $userId
            ? null
            : self::by($other, $row->checked_out_time ?: 'now', true);
    }

    /**
     * @param   string  $date  As in the database.
     */
    public static function by(int $userId, string $date, bool $isOpen = false): self
    {
        return new self(
            (string) Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userId)->name,
            Factory::getDate($date)->toISO8601(),
            $isOpen
        );
    }
}
