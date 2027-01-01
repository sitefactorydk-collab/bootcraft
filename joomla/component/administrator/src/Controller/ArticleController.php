<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Controller;

use Joomla\CMS\Router\Route;
use Sitefactory\Bootcraft\Administrator\Article\ArticleFields;
use Sitefactory\Bootcraft\Administrator\Model\ArticleModel;
use Sitefactory\Bootcraft\Renderer\FieldValues;
use Sitefactory\Bootcraft\Renderer\NoFields;

defined('_JEXEC') or die;

/**
 * The layouts of articles in the editor.
 */
class ArticleController extends AttachedController
{
    /**
     * @var string
     */
    protected $option = 'com_bootcraft';

    protected static function kind(): string
    {
        return 'article';
    }

    protected function model(): ArticleModel
    {
        return $this->getModel('Article', 'Administrator', ['ignore_request' => true]);
    }

    protected function fields(int $id): FieldValues
    {
        $article = $this->model()->article($id);

        return $article === null ? new NoFields() : new ArticleFields($article);
    }

    protected static function listUrl(): string
    {
        return Route::_('index.php?option=com_content&view=articles', false);
    }
}
