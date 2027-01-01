<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Article;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Log\Log;
use Joomla\Component\Fields\Administrator\Helper\FieldsHelper;
use Sitefactory\Bootcraft\Administrator\Model\ArticleModel;
use Sitefactory\Bootcraft\Renderer\FieldValues;
use Throwable;

defined('_JEXEC') or die;

/**
 * Joomla's custom fields of one article. Joomla leaves out what the user may not see, and the plugin of each field
 * makes its HTML, as it does above and below an article.
 */
final class ArticleFields implements FieldValues
{
    /** @var array<string, object>|null */
    private ?array $fields = null;

    /**
     * @param   object  $article  With "id", "catid" and "language".
     */
    public function __construct(private readonly object $article)
    {
    }

    public function field(string $name, bool $withLabel): string
    {
        $field = $this->all()[$name] ?? null;

        if ($field === null || (string) $field->value === '') {
            return '';
        }

        // Joomla gives the same object to other places on the page.
        $field         = clone $field;
        $field->params = clone $field->params;
        $field->params->set('showlabel', $withLabel ? 1 : 0);

        try {
            return trim((string) FieldsHelper::render(
                ArticleModel::CONTEXT,
                'field.' . $field->params->get('layout', 'render'),
                ['item' => $this->article, 'context' => ArticleModel::CONTEXT, 'field' => $field]
            ));
        } catch (Throwable $e) {
            self::report($e);

            return '';
        }
    }

    /**
     * Every field that the article can have, for the editor.
     *
     * @return  list<array{name: string, title: string, html: string, labelled: string}>
     */
    public function describe(): array
    {
        return array_map(fn (object $field): array => [
            'name'     => $field->name,
            'title'    => $field->title,
            'html'     => $this->field($field->name, false),
            'labelled' => $this->field($field->name, true),
        ], array_values($this->all()));
    }

    /**
     * @return  array<string, object>
     */
    private function all(): array
    {
        if ($this->fields !== null) {
            return $this->fields;
        }

        $this->fields = [];

        if (!ComponentHelper::isEnabled('com_fields')) {
            return [];
        }

        $app      = Factory::getApplication();
        // As Joomla does: an article for all languages can have fields for one of them.
        $language = $app->isClient('site') && Multilanguage::isEnabled() && $this->article->language === '*'
            ? $app->getLanguage()->getTag()
            : null;

        try {
            foreach (FieldsHelper::getFields(ArticleModel::CONTEXT, $this->article, true) as $field) {
                if ($language === null || in_array($field->language, ['*', $language], true)) {
                    $this->fields[$field->name] = $field;
                }
            }
        } catch (Throwable $e) {
            // The plugin of a field can fail in any way. The rest of the article must not depend on it.
            self::report($e);
        }

        return $this->fields;
    }

    private static function report(Throwable $e): void
    {
        Log::add("The custom fields of an article cannot be shown: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');
    }
}
