<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\SFPageBuilder\Administrator\Helper;

use Joomla\CMS\Response\JsonResponse;

defined('_JEXEC') or die;

/**
 * For tasks that the editor calls.
 */
trait JsonAnswer
{
    /**
     * Without "data" in the answer, the editor asks for a new form token and tries again.
     *
     * @param   array<string, mixed>|null  $data
     */
    private function answer(int $status, ?array $data, string $message = ''): void
    {
        $this->app->setHeader('status', (string) $status, true);
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->allowCache(false);
        $this->app->sendHeaders();

        echo new JsonResponse($data, $message, $status !== 200, true);

        $this->app->close();
    }
}
