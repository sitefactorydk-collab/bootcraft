<?php

/**
 * Tests Joomla's custom fields inside the layouts of articles: the element "Custom field", what visitors may see, and
 * the codes that people can type into texts.
 *
 * install-cycle.sh runs this after modules.php. By hand, on a test site only:
 * php tests/joomla/fields.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

/**
 * Makes a field for articles that does not appear by itself.
 *
 * @param array<string, mixed> $more Other columns.
 */
function addField(string $name, string $type, array $more = []): int
{
    $columns = $more + [
        'context' => 'com_content.article', 'title' => ucfirst($name), 'name' => $name, 'label' => ucfirst($name),
        'type' => $type, 'state' => 1, 'access' => 1, 'language' => '*', 'fieldparams' => '{}',
        'description' => '', 'params' => '{"display":"0","showlabel":"1"}', 'note' => '', 'default_value' => '',
        'created_time' => '2026-01-01 00:00:00', 'modified_time' => '2026-01-01 00:00:00',
    ];
    sql('INSERT INTO #__fields (' . implode(', ', array_keys($columns)) . ') VALUES ('
        . implode(', ', array_fill(0, count($columns), '?')) . ')', array_values($columns));

    return (int) value('SELECT MAX(id) FROM #__fields');
}

function setValue(int $field, int $article, string $value): void
{
    sql('DELETE FROM #__fields_values WHERE field_id = ? AND item_id = ?', [$field, $article]);
    sql(
        'INSERT INTO #__fields_values (field_id, item_id, value) VALUES (?, ?, ?)',
        [$field, (string) $article, $value]
    );
}

/**
 * The layout of the article as visitors see it.
 */
function shownLayout(Browser $browser, int $id): string
{
    $html = $browser->get("index.php?option=com_content&view=article&id=$id");

    return preg_match('~<div class="com-bootcraft-page com-bootcraft-article">(.*?)</section>~s', $html, $match)
        ? $match[1]
        : 'no layout';
}

function openArticle(Browser $browser, int $id): array
{
    return editorOptions($browser->get("administrator/index.php?option=com_bootcraft&task=article.edit&id=$id"));
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);

sql("INSERT INTO #__content (title, alias, introtext, `fulltext`, state, catid, created, modified, publish_up, access,"
    . " language, images, urls, attribs, metadata, metakey, metadesc)"
    . " VALUES ('Fields', 'fields', '', '', 1, 2, '2026-01-01', '2026-01-01', '2026-01-01', 1, '*', '{}', '{}', '{}',"
    . " '{}', '', '')");
$id = (int) value('SELECT MAX(id) FROM #__content');
sql("INSERT INTO #__workflow_associations (item_id, stage_id, extension) VALUES (?, 1, 'com_content.article')", [$id]);

$price  = addField('price', 'text');
$secret = addField('secret', 'text', ['access' => 3]);
$photo  = addField('photo', 'media');
$hours  = addField('hours', 'editor');
addField('nothing', 'text');
addField('contact-only', 'text', ['context' => 'com_contact.contact']);
setValue($price, $id, '5 < 6 EUR');
setValue($secret, $id, 'hush');
setValue($photo, $id, '{"imagefile":"images/photo.jpg","alt_text":"A house"}');
setValue($hours, $id, '<p>From <strong>9</strong></p>');

echo "Custom fields in the editor\n";
$options = openArticle($admin, $id);
$fields  = array_column($options['fields'] ?? [], null, 'name');
check(
    'it knows the fields of articles',
    array_keys($fields) === ['price', 'secret', 'photo', 'hours', 'nothing'],
    json_encode(array_keys($fields))
);
check('with the HTML of their values', has($fields['price']['html'] ?? '', '5 &lt; 6 EUR')
    && !has($fields['price']['html'], 'Price') && has($fields['price']['labelled'], 'Price'), json_encode($fields));
check(
    'also of images',
    has($fields['photo']['html'] ?? '', '<img', 'images/photo.jpg', 'A house'),
    json_encode($fields['photo'] ?? null)
);
check('and without one', ($fields['nothing']['labelled'] ?? null) === '');
$element = static fn (string $name, bool $label = true): array => element("f-$name", 'field', [
    'field' => $name, 'showLabel' => $label,
]);
$layout  = page(
    element('h1', 'heading', ['text' => 'A house', 'level' => 2]),
    element('t1', 'text', ['content' => '<p>Here are some more words.</p>']),
    $element('price'),
    $element('secret'),
    $element('photo', false),
    $element('hours', false),
    $element('nothing'),
    $element('deleted'),
);
$answer  = callTask($admin, 'article.saveContent', $options['token'] ?? 'none', [
    'id' => $id, 'content' => $layout, 'revision' => $options['revision'] ?? '',
]);
check('a layout with fields is saved', $answer['success'], json_encode($answer));
$versions = callTask($admin, 'article.versions', $options['token'], ['id' => $id])['data']['versions'] ?? [];
$version  = callTask($admin, 'article.version', $options['token'], ['id' => $id, 'version' => $versions[0]['id'] ?? 0]);
check(
    'the preview of a version has their values',
    has($version['data']['html'] ?? '', '5 &lt; 6 EUR', 'hush'),
    json_encode($version)
);

echo "For visitors\n";
$html = shownLayout($visitor, $id);
$inPlace = '~words\.</p></div>\s*<div class="bootcraft-custom-field">.*5 &lt; 6 EUR~s';
check('a value appears in its place', preg_match($inPlace, $html) === 1, $html);
check('with its label', has($html, 'Price'), $html);
check('without one if it is switched off', has($html, 'images/photo.jpg') && !has($html, 'Photo'), $html);
check('formatted text stays', has($html, 'From <strong>9</strong>'), $html);
check('what they may not see is not there', !has($html, 'hush') && !has($html, 'Secret'), $html);
check('fields without a value leave nothing', substr_count($html, 'bootcraft-custom-field') === 3, $html);
check('the style sheet is loaded', has(
    $visitor->get("index.php?option=com_content&view=article&id=$id"),
    'com_bootcraft/css/field.css'
));
$copy = value('SELECT CONCAT(introtext, `fulltext`) FROM #__content WHERE id = ?', [$id]);
check('the readable copy has no values, because they can change', has($copy, 'some more words')
    && !has($copy, '5 &lt;') && !has($copy, '{field'), $copy);
setValue($price, $id, '7');
check('a new value appears without saving the layout', has(shownLayout($visitor, $id), '>7<'));
sql('UPDATE #__fields SET access = 1 WHERE id = ?', [$secret]);
check('and a field with other permissions, too', has(shownLayout($visitor, $id), 'hush'));
sql('UPDATE #__fields SET state = 0 WHERE id = ?', [$price]);
check('but not one that is switched off', !has(shownLayout($visitor, $id), 'Price'));
sql('UPDATE #__fields SET state = 1 WHERE id = ?', [$price]);
sql("INSERT INTO #__fields_categories (field_id, category_id) VALUES (?, 99)", [$price]);
check('nor one for other categories', !has(shownLayout($visitor, $id), 'Price'));
sql('DELETE FROM #__fields_categories WHERE field_id = ?', [$price]);

echo "On other pages\n";
save($admin, 0, ['title' => 'No fields', 'alias' => 'no-fields', 'content' => page(
    element('h1', 'heading', ['text' => 'Only this', 'level' => 2]),
    $element('price')
)]);
$page = newest();
$html = $visitor->get("index.php?option=com_bootcraft&view=page&id=$page");
check('visitors see nothing', has($html, 'Only this') && !has($html, 'bootcraft-custom-field'));
check('and the editor does not offer fields', !array_key_exists('fields', editorOptions(openEditor($admin, $page))));
act($admin, 'trash', $page);
act($admin, 'delete', $page);

echo "Codes in texts\n";
$options = openArticle($admin, $id);
$answer  = callTask($admin, 'article.saveContent', $options['token'] ?? 'none', [
    'id' => $id, 'content' => page(element('t1', 'text', ['content' => "<p>It costs {field $price} today.</p>"])),
    'revision' => $options['revision'] ?? '',
]);
check('Joomla replaces them in the layout', $answer['success']
    && preg_match('~It costs.*>7<.*today~s', shownLayout($visitor, $id)) === 1, shownLayout($visitor, $id));

echo "Without Joomla's fields\n";
sql("UPDATE #__extensions SET enabled = 0 WHERE element = 'com_fields'");
clearCache();
$admin->get('administrator/index.php');
check('the article still works', has(shownLayout($visitor, $id), 'It costs'));
sql("UPDATE #__extensions SET enabled = 1 WHERE element = 'com_fields'");
clearCache();

$admin->post('administrator/index.php?option=com_bootcraft', [
    'task' => 'article.cancel', 'id' => $id, $admin->token(LIST_VIEW) => 1,
]);
sql('DELETE FROM #__content WHERE id = ?', [$id]);
sql('DELETE FROM #__workflow_associations WHERE item_id = ?', [$id]);
sql('DELETE FROM #__bootcraft_articles WHERE article_id = ?', [$id]);
sql('DELETE FROM #__history WHERE item_id = ?', ["com_bootcraft.article.$id"]);
sql('DELETE FROM #__fields_values WHERE item_id = ?', [(string) $id]);
sql("DELETE FROM #__fields WHERE name IN ('price', 'secret', 'photo', 'hours', 'nothing', 'contact-only')");

check('', true);
