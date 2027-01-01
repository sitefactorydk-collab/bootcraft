<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Page;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Sitefactory\Bootcraft\Administrator\Extension\BootcraftComponent;
use Sitefactory\Bootcraft\Administrator\Model\PageModel;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\Problem;

defined('_JEXEC') or die;

/**
 * What the models of articles and modules have in common: layouts that belong to something of Joomla. It is for
 * models that implement EditableContent.
 */
trait SavesContent
{
    /** @var Problem[] */
    private array $problems = [];

    private ?Conflict $conflict = null;

    /** @var array{content: string, revision: string} */
    private array $saved = ['content' => '', 'revision' => ''];

    /**
     * "article" or "module".
     */
    abstract private static function kind(): string;

    /**
     * Nobody else saves the same thing while this runs.
     */
    abstract private function saveNow(int $id, string $content, string $seen): bool;

    /**
     * Whether raw HTML can be added and changed here. Without it, what is there already can stay.
     */
    public function mayUseHtml(): bool
    {
        return (bool) $this->getCurrentUser()->authorise(PageModel::HTML, 'com_bootcraft');
    }

    /**
     * @throws InvalidPage
     */
    public function readContent(string $content): Page
    {
        return $this->component()->getPageReader()->readStored($content);
    }

    public function saveContent(int $id, string $content, string $seen): bool
    {
        $this->problems = [];
        $this->conflict = null;

        $isSaved = SaveLock::run(
            $this->getDatabase(),
            self::kind() . "-$id",
            fn (): bool => $this->saveNow($id, $content, $seen)
        );

        if ($isSaved === null) {
            $this->setError(Text::_('COM_BOOTCRAFT_ERROR_PAGE_BUSY'));
        }

        return $isSaved === true;
    }

    public function getSaved(): array
    {
        return $this->saved;
    }

    public function getConflict(): ?Conflict
    {
        return $this->conflict;
    }

    public function getProblems(): array
    {
        return PageModel::describeProblems($this->problems);
    }

    /**
     * Whether nobody else is in the way. Otherwise, getConflict() says who is.
     */
    private function isFree(?Conflict $conflict): bool
    {
        $this->conflict = $conflict;

        if ($conflict !== null) {
            $this->setError(Text::_($conflict->isOpen
                ? 'COM_BOOTCRAFT_ERROR_PAGE_RESERVED'
                : 'COM_BOOTCRAFT_ERROR_PAGE_CHANGED'));
        }

        return $conflict === null;
    }

    /**
     * Checks the content. The same rules apply as for pages.
     *
     * @param   string  $saved  What is stored now, or an empty text.
     *
     * @return  Page|null  Null if something is wrong. getProblems() then says what.
     */
    private function check(string $content, string $saved): ?Page
    {
        try {
            $before = $saved === '' ? null : $this->readContent($saved);
        } catch (InvalidPage) {
            // It is damaged. The user must be able to replace it.
            $before = null;
        }

        try {
            return $this->component()->getPageReader()->read(
                $content,
                $before,
                ComponentHelper::filterText(...),
                $this->mayUseHtml()
            );
        } catch (InvalidPage $e) {
            $this->problems = $e->problems;

            return null;
        }
    }

    private function component(): BootcraftComponent
    {
        return Factory::getApplication()->bootComponent('com_bootcraft');
    }
}
