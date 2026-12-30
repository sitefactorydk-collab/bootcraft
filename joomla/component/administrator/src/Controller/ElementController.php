<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Controller;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Sitefactory\SFPageBuilder\Administrator\Element\ElementRepository;
use Sitefactory\SFPageBuilder\Elements\CustomElement;
use Sitefactory\SFPageBuilder\Elements\InvalidDefinition;
use Sitefactory\SFPageBuilder\Mcp\Refused;

defined('_JEXEC') or die;

/**
 * Approves, removes, imports and exports the elements that were made on this website. ElementRepository checks the
 * permissions.
 */
class ElementController extends BaseController
{
    /** Larger than any element can be. */
    private const MAX_FILE = 1_000_000;

    /**
     * @var string
     */
    protected $option = 'com_sfpagebuilder';

    public function approve(): void
    {
        $this->change(static function (ElementRepository $elements, string $type, string $revision): string {
            $elements->approve($type, $revision);

            return 'COM_SFPAGEBUILDER_ELEMENT_WAS_APPROVED';
        }, true);
    }

    public function discard(): void
    {
        $this->change(static function (ElementRepository $elements, string $type, string $revision): string {
            $elements->removeDraft($type, $revision);

            return 'COM_SFPAGEBUILDER_ELEMENT_WAS_DISCARDED';
        });
    }

    public function delete(): void
    {
        $this->change(static function (ElementRepository $elements, string $type, string $revision): string {
            $elements->delete($type, $revision);

            return 'COM_SFPAGEBUILDER_ELEMENT_WAS_DELETED';
        });
    }

    /**
     * Sends the newest version as a file.
     */
    public function export(): void
    {
        $this->checkToken();

        try {
            $type   = $this->type();
            $record = $this->elements()->get($type) ?? throw new Refused(
                Text::sprintf('COM_SFPAGEBUILDER_ELEMENT_ERROR_NOT_FOUND', $type)
            );
        } catch (Refused $e) {
            $this->refuse($e->getMessage());

            return;
        }

        $name = ElementRepository::name($type);
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->setHeader('Content-Disposition', "attachment; filename=\"$name.element.json\"", true);
        $this->app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $this->app->allowCache(false);
        $this->app->sendHeaders();

        echo $record->newest()->toJson(true);

        $this->app->close();
    }

    /**
     * Reads a file as a draft. Somebody still has to approve it.
     */
    public function import(): void
    {
        $this->checkToken();

        // "raw", because Joomla would refuse a file with JavaScript in it. The element is checked instead.
        $file = $this->input->files->get('file', null, 'raw');
        $path = is_array($file) ? $file['tmp_name'] ?? '' : '';

        if (
            !is_string($path)
            || ($file['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_uploaded_file($path)
            || filesize($path) > self::MAX_FILE
        ) {
            $this->refuse(Text::_('COM_SFPAGEBUILDER_ELEMENT_NO_FILE'));

            return;
        }

        try {
            $element  = CustomElement::fromJson((string) file_get_contents($path));
            $elements = $this->elements();
            $record   = $elements->get($element->definition->type);

            if ($record?->draft !== null) {
                throw new Refused(Text::sprintf('COM_SFPAGEBUILDER_ELEMENT_HAS_DRAFT', $record->type));
            }

            $record = $elements->saveDraft($element, $record?->revision());
        } catch (Refused $e) {
            $this->refuse($e->getMessage());

            return;
        } catch (InvalidDefinition $e) {
            $this->refuse(Text::sprintf('COM_SFPAGEBUILDER_ELEMENT_ERROR_INVALID', $e->getMessage()));

            return;
        }

        $this->setMessage(Text::_('COM_SFPAGEBUILDER_ELEMENT_WAS_IMPORTED'));
        $this->setRedirect(self::url($record->type));
    }

    /**
     * @param   callable(ElementRepository, string, string): string  $do     Returns the key of the message.
     * @param   bool                                                 $stays  Whether to show the element again.
     */
    private function change(callable $do, bool $stays = false): void
    {
        $this->checkToken();

        try {
            $type = $this->type();
            $this->setMessage(Text::_($do($this->elements(), $type, $this->input->post->getAlnum('revision', ''))));
        } catch (Refused $e) {
            $this->refuse($e->getMessage());

            return;
        }

        $this->setRedirect(self::url($stays ? $type : null));
    }

    private function elements(): ElementRepository
    {
        return new ElementRepository(
            Factory::getContainer()->get(DatabaseInterface::class),
            $this->app->getIdentity()
        );
    }

    private function type(): string
    {
        return CustomElement::VENDOR . '/' . $this->input->post->getCmd('name', '');
    }

    private function refuse(string $reason): void
    {
        $this->setMessage(htmlspecialchars($reason, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'error');
        $this->setRedirect(self::url());
    }

    private static function url(?string $type = null): string
    {
        return Route::_('index.php?option=com_sfpagebuilder&view=' . ($type === null
            ? 'elements'
            : 'element&name=' . ElementRepository::name($type)), false);
    }
}
