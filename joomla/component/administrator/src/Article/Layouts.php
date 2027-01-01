<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\Article;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Sitefactory\Bootcraft\Administrator\Page\PageHistory;
use Sitefactory\Bootcraft\Renderer\ReadableCopy;

defined('_JEXEC') or die;

/**
 * The layouts of articles. The article itself has a readable copy as its normal text, and the layout remembers the
 * fingerprint of it. Only while both belong together, the layout is shown. So whoever changes the text in another way,
 * such as a web service, an import or an older version, gets what they expect: their text.
 */
final class Layouts
{
    private const TABLE = '#__bootcraft_articles';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * Identifies the text of an article.
     */
    public static function fingerprint(object $article): string
    {
        return ReadableCopy::fingerprint($article->introtext . "\n" . $article->fulltext);
    }

    /**
     * @return  object|null  With "content", "text" and "active", or null if the article has never had a layout.
     */
    public function row(int $articleId): ?object
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['content', 'text', 'active']))
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('article_id') . ' = :id')
            ->bind(':id', $articleId, ParameterType::INTEGER);

        return $this->db->setQuery($query)->loadObject();
    }

    /**
     * The layout that visitors see instead of the text, as JSON. It is null if they see the text.
     *
     * @param   object  $article  With "id", "introtext" and "fulltext".
     */
    public function shown(object $article): ?string
    {
        $row = $this->row((int) $article->id);

        if ($row === null || !$row->active) {
            return null;
        }

        $text = self::fingerprint($article);

        // If Joomla has brought back an older version of the article, its layout is in our own versions.
        return $row->text === $text
            ? $row->content
            : (new PageHistory($this->db, 'article'))->contentFor((int) $article->id, $text);
    }

    /**
     * @param   string  $text  The fingerprint of the text that belongs to it.
     */
    public function save(int $articleId, string $content, string $text, int $userId): void
    {
        $row = (object) [
            'article_id'  => $articleId,
            'content'     => $content,
            'text'        => $text,
            'active'      => 1,
            'modified'    => Factory::getDate()->toSql(),
            'modified_by' => $userId,
        ];

        if ($this->row($articleId) === null) {
            $this->db->insertObject(self::TABLE, $row);
        } else {
            $this->db->updateObject(self::TABLE, $row, 'article_id');
        }
    }

    /**
     * From now on, visitors see the text. The layout is kept, so that people can go back to it.
     */
    public function switchOff(int $articleId): void
    {
        $query = $this->db->createQuery()
            ->update($this->db->quoteName(self::TABLE))
            ->set($this->db->quoteName('active') . ' = 0')
            ->where($this->db->quoteName('article_id') . ' = :id')
            ->bind(':id', $articleId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    /**
     * Deletes the layout of an article and all of its versions.
     */
    public function forget(int $articleId): void
    {
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('article_id') . ' = :id')
            ->bind(':id', $articleId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();

        (new PageHistory($this->db, 'article'))->forget($articleId);
    }
}
