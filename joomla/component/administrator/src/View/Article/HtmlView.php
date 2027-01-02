<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\View\Article;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Sitefactory\Bootcraft\Administrator\Article\ArticleFields;
use Sitefactory\Bootcraft\Administrator\Controller\ArticleController;
use Sitefactory\Bootcraft\Administrator\Helper\EditorScreen;
use Sitefactory\Bootcraft\Administrator\Model\ArticleModel;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Node;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Site\Service\SiteAddress;

defined('_JEXEC') or die;

/**
 * The editor for the content of an article. If the article has a text that does not belong to a layout, and there is
 * something to decide, it asks first.
 */
class HtmlView extends BaseHtmlView
{
    protected object $article;

    /** The content for the editor, or null if the user has to choose first. */
    protected ?string $content = null;

    /** @var array{layout: ?string, text: ?string, lost: string[]} */
    protected array $beginnings = ['layout' => null, 'text' => null, 'lost' => []];

    /** Whether the layout is damaged, and cannot be opened. */
    protected bool $isDamaged = false;

    /**
     * @param   string|null  $tpl  The name of the template file to parse.
     */
    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        /** @var ArticleModel $model */
        $model         = $this->getModel();
        $id            = $app->getInput()->getInt('id', 0);
        $this->article = $model->article($id);

        $this->setDocumentTitle(Text::sprintf('COM_BOOTCRAFT_EDITOR_TITLE', $this->article->title));

        $shown = $model->contentOf($id);
        $page  = $this->choose($model, $id, $shown, $app->getInput()->getCmd('from', ''));

        if ($page !== null) {
            $this->content = $page->toJson();
            EditorScreen::prepare($this->getDocument(), [
                'kind'        => 'article',
                'id'          => $id,
                // What this window shows. Saving fails if somebody else has saved the article since then.
                'revision'    => $model->revisionOf($id),
                // The article still has its text. Until it is saved here, nothing changes for visitors.
                'isUnsaved'   => $shown === '' && $page->root !== [],
                'unavailable' => array_map(static fn (Node $node): string => $node->id, $page->unavailable()),
                // Only for the look of the editor. The server checks it on every save.
                'mayUseHtml'  => $model->mayUseHtml(),
                'editUrl'     => Route::_(ArticleController::getEditorUrl($id), false),
                'settingsUrl' => Route::_("index.php?option=com_content&task=article.edit&id=$id", false),
                'fields'      => (new ArticleFields($this->article))->describe(),
                'viewUrl'     => (int) $this->article->state === 1 ? SiteAddress::of(RouteHelper::getArticleRoute(
                    "$id:{$this->article->alias}",
                    (int) $this->article->catid,
                    $this->article->language
                )) : null,
            ]);
        }

        parent::display($tpl);
    }

    /**
     * @param   string  $shown  The layout that visitors see, or an empty text.
     * @param   string  $from   What the user has chosen: "layout", "text" or "empty".
     */
    private function choose(ArticleModel $model, int $id, string $shown, string $from): ?Page
    {
        if ($from === 'empty') {
            return new Page([]);
        }

        if ($shown !== '') {
            return $this->read($model, $shown);
        }

        $this->beginnings = $model->beginnings($id);
        ['layout' => $layout, 'text' => $text, 'lost' => $lost] = $this->beginnings;

        // Nothing has changed since the layout was switched off, or there is no text that could be used instead.
        if ($layout !== null && ($from === 'layout' || ($from === '' && $model->fitsText($id)))) {
            return $this->read($model, $layout);
        }

        if ($from === 'text' || ($layout === null && $lost === [])) {
            return $text === null ? new Page([]) : $this->read($model, $text);
        }

        return null;
    }

    private function read(ArticleModel $model, string $content): ?Page
    {
        try {
            return $model->readContent($content);
        } catch (InvalidPage) {
            $this->isDamaged = true;

            return null;
        }
    }

    protected function beginUrl(string $from): string
    {
        return Route::_(ArticleController::getScreenUrl((int) $this->article->id) . "&from=$from");
    }
}
