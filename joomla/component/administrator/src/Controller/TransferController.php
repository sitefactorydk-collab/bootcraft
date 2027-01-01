<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Controller;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Utility\Utility;
use Joomla\Utilities\ArrayHelper;
use Sitefactory\Bootcraft\Administrator\Model\TransferModel;
use Sitefactory\Bootcraft\Administrator\Transfer\ImportResult;
use Sitefactory\Bootcraft\Mcp\Refused;
use Sitefactory\Bootcraft\Transfer\InvalidArchive;
use Throwable;

defined('_JEXEC') or die;

/**
 * Sends pages and saved sections as a file, and reads such a file. TransferModel checks the permissions.
 */
class TransferController extends BaseController
{
    /** How many names a message lists. */
    private const SHOWN = 20;

    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    /**
     * The button in the page list. The next screen shows what the file will hold.
     */
    public function choose(): void
    {
        $this->checkToken();
        $this->setRedirect(self::url($this->ids('cid')));
    }

    public function export(): void
    {
        $this->checkToken();

        $pages    = $this->ids('pages');
        $sections = $this->ids('sections');
        $file     = null;

        if ($pages === [] && $sections === []) {
            $this->setMessage(Text::_('COM_BOOTCRAFT_TRANSFER_NOTHING_CHOSEN'), 'warning');
            $this->setRedirect(self::url());

            return;
        }

        try {
            $export = $this->model()->collect($pages, $sections);
            $file   = $this->model()->write($export);
        } catch (Refused $e) {
            $this->refuse($e->getMessage(), $pages);

            return;
        } catch (Throwable $e) {
            $this->fail($e, $pages);

            return;
        }

        // The name of the page, or that of the website.
        $name = count($export->pages) === 1 ? $export->pages[0]->alias : (string) $this->app->get('sitename');
        $name = ApplicationHelper::stringURLSafe($name, 'en-GB');
        $name = trim((string) preg_replace('/[^a-z0-9-]+/', '-', $name), '-') ?: 'pages';

        $this->app->setHeader('Content-Type', 'application/zip', true);
        $this->app->setHeader('Content-Disposition', "attachment; filename=\"$name.bootcraft.zip\"", true);
        $this->app->setHeader('Content-Length', (string) filesize($file), true);
        $this->app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $this->app->allowCache(false);
        $this->app->sendHeaders();

        // A large file must not have to fit into the memory.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        // If the user stops the download, the file must still be deleted.
        ignore_user_abort(true);
        readfile($file);
        unlink($file);

        $this->app->close();
    }

    public function import(): void
    {
        // PHP throws everything away if the file is larger than it accepts, also the form token.
        if ($this->input->post->count() === 0 && $this->input->server->getInt('CONTENT_LENGTH', 0) > 0) {
            $this->refuse(self::tooLarge());

            return;
        }

        $this->checkToken();

        // "raw", because Joomla would refuse a file with JavaScript in it. ArchiveReader checks it instead.
        $file  = $this->input->files->get('file', null, 'raw');
        $path  = is_array($file) ? $file['tmp_name'] ?? '' : '';
        $error = is_array($file) ? $file['error'] ?? UPLOAD_ERR_NO_FILE : UPLOAD_ERR_NO_FILE;

        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $this->refuse(self::tooLarge());

            return;
        }

        if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            $this->refuse(Text::_('COM_BOOTCRAFT_TRANSFER_NO_FILE'));

            return;
        }

        try {
            $result = $this->model()->import($path, $this->input->post->getCmd('look', 'original') !== 'site');
        } catch (Refused $e) {
            $this->refuse($e->getMessage() . ' ' . Text::_('COM_BOOTCRAFT_TRANSFER_NOTHING_IMPORTED'));

            return;
        } catch (InvalidArchive $e) {
            Log::add("A file was not imported: {$e->getMessage()}", Log::WARNING, 'com_bootcraft');
            $this->refuse(Text::_('COM_BOOTCRAFT_TRANSFER_ERROR_' . strtoupper($e->reason))
                . ' ' . Text::_('COM_BOOTCRAFT_TRANSFER_NOTHING_IMPORTED'));

            return;
        } catch (Throwable $e) {
            $this->fail($e);

            return;
        }

        $this->tell($result);
        $this->setRedirect($result->drafts !== []
            ? Route::_('index.php?option=com_bootcraft&view=elements', false)
            : self::url());
    }

    private function tell(ImportResult $result): void
    {
        if ($result->drafts !== []) {
            $this->message('COM_BOOTCRAFT_TRANSFER_NEEDS_APPROVAL', $result->drafts, 'warning');

            return;
        }

        if ($result->pages !== []) {
            $this->message('COM_BOOTCRAFT_TRANSFER_PAGES_IMPORTED', $result->pages, 'message');
        }

        if ($result->sections !== []) {
            $this->message('COM_BOOTCRAFT_TRANSFER_SECTIONS_IMPORTED', $result->sections, 'message');
        }

        foreach (
            [
                'COM_BOOTCRAFT_TRANSFER_DESIGN_ADDED'  => $result->design,
                'COM_BOOTCRAFT_TRANSFER_DESIGN_LOST'   => $result->lostDesign,
                'COM_BOOTCRAFT_TRANSFER_FILES_MISSING' => $result->missing,
                'COM_BOOTCRAFT_TRANSFER_LINKS'         => $result->links,
                'COM_BOOTCRAFT_TRANSFER_LANGUAGES'     => $result->languages,
                'COM_BOOTCRAFT_TRANSFER_DIFFERENT'     => $result->different,
            ] as $key => $names
        ) {
            if ($names !== []) {
                $this->message($key, $names, $key === 'COM_BOOTCRAFT_TRANSFER_DESIGN_ADDED' ? 'info' : 'warning');
            }
        }
    }

    /**
     * @param   string[]  $names  What the message lists. They come from the file.
     */
    private function message(string $key, array $names, string $type): void
    {
        $shown = array_map(
            static fn (string $name): string => htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            array_slice($names, 0, self::SHOWN)
        );

        if (count($names) > self::SHOWN) {
            $shown[] = Text::plural('COM_BOOTCRAFT_N_MORE_PROBLEMS', count($names) - self::SHOWN);
        }

        $this->app->enqueueMessage(
            Text::_($key) . '<ul><li>' . implode('</li><li>', $shown) . '</li></ul>',
            $type
        );
    }

    /**
     * @param   int[]  $pages  What the user had chosen.
     */
    private function fail(Throwable $e, array $pages = []): void
    {
        Log::add("Export or import failed: $e", Log::ERROR, 'com_bootcraft');
        $this->refuse(Text::sprintf('COM_BOOTCRAFT_TRANSFER_ERROR_FAILED', $e->getMessage()), $pages);
    }

    /**
     * @param   int[]  $pages  What the user had chosen.
     */
    private function refuse(string $reason, array $pages = []): void
    {
        $this->setMessage(htmlspecialchars($reason, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 'error');
        // With the same pages, the screen would show the same error again.
        $this->setRedirect($pages === [] ? self::url() : Route::_('index.php?option=com_bootcraft&view=pages', false));
    }

    private static function tooLarge(): string
    {
        return Text::sprintf(
            'COM_BOOTCRAFT_TRANSFER_ERROR_UPLOAD_LIMIT',
            HTMLHelper::_('number.bytes', Utility::getMaxUploadSize())
        );
    }

    /**
     * @return int[]
     */
    private function ids(string $name): array
    {
        return array_values(array_filter(
            ArrayHelper::toInteger((array) $this->input->post->get($name, [], 'array')),
            static fn (int $id): bool => $id > 0
        ));
    }

    private function model(): TransferModel
    {
        return $this->getModel('Transfer', 'Administrator', ['ignore_request' => true]);
    }

    /**
     * @param   int[]  $pages  The pages to export.
     */
    private static function url(array $pages = []): string
    {
        return Route::_('index.php?option=com_bootcraft&view=transfer'
            . ($pages === [] ? '' : '&pages=' . implode(',', $pages)), false);
    }
}
