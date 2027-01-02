<?php

/**
 * Tests that visitors find our pages with Joomla's Smart Search, and only those that they may see.
 *
 * install-cycle.sh runs this after tools.php. By hand, on a test site only:
 * php tests/joomla/search.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

/**
 * Whether this page is in the index. The site has others.
 */
function isIndexed(int $id): bool
{
    return value('SELECT COUNT(*) FROM #__finder_links WHERE url = ?', [
        "index.php?option=com_bootcraft&view=page&id=$id",
    ]) == 1;
}

/**
 * Changes the settings of a page with its form.
 *
 * @param array<string, mixed> $fields
 */
function change(Browser $browser, int $id, array $fields): void
{
    $settings = ['title', 'alias', 'published', 'access', 'language', 'robots', 'metadesc', 'publish_up'];
    save($browser, $id, $fields + sql('SELECT ' . implode(', ', $settings) . ' FROM ' . TABLE . ' WHERE id = ?', [
        $id,
    ])[0]);
    closePage($browser, $id);
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);
// Visitors see the title of the page as a link if they find it.
$finds = static fn (string $word): bool => has(
    $visitor->get('index.php?option=com_finder&view=search&q=' . rawurlencode($word)),
    'result__title',
    'Workshop'
);

echo "Smart Search\n";
sql('DELETE FROM #__finder_links');
save($admin, 0, ['title' => 'Workshop', 'alias' => 'workshop', 'metadesc' => 'Besides, a marmalade', 'content' => page(
    element('h1', 'heading', ['text' => 'Bicycles and lanterns']),
    element('t1', 'text', ['content' => '<p>We repair every <strong>gearwheel</strong>.</p>']),
    element('b1', 'button', ['label' => 'Appointment', 'link' => ['url' => '/book', 'newTab' => false]])
)]);
$page = newest();
check('a published page is in the index', isIndexed($page));
check('visitors find it by its title', $finds('workshop'));
check('by a heading', $finds('lanterns'));
check('by a text', $finds('gearwheel'));
check('and by its description', $finds('marmalade'));
$html = $visitor->get('index.php?option=com_finder&view=search&q=gearwheel');
preg_match('~class="result__title-link"[^>]*href="([^"]+)"|href="([^"]+)"[^>]*class="result__title-link"~', $html, $to);
$to   = ltrim(html_entity_decode($to[1] ?? '' ?: $to[2] ?? ''), '/');
check('the result leads to the page', has($visitor->get($to), 'lanterns') && $visitor->status === 200, $to);
check('it shows the beginning, without markup', has($html, 'Bicycles and lanterns')
    && !has($html, '&lt;h2', 'schemaVersion'));
check('names of elements are not found', !$finds('schemaVersion') && !$finds('newTab'));

echo "Changes\n";
saveContent($admin, $page, page(element('h1', 'heading', ['text' => 'Only trumpets now'])));
closePage($admin, $page);
check('a change in the editor is found at once', $finds('trumpets') && !$finds('gearwheel'));
act($admin, 'unpublish', $page);
check('a page that is not published is not found', !$finds('trumpets'));
act($admin, 'publish', $page);
check('afterwards, it is again', $finds('trumpets'));
change($admin, $page, ['access' => 3]);
check('nor is one that the visitor may not see', !$finds('trumpets'));
change($admin, $page, ['access' => 1, 'publish_up' => '2099-01-01 00:00:00']);
check('or one that is not published yet', !$finds('trumpets'));
change($admin, $page, ['publish_up' => '']);
check('without these, it is found', $finds('trumpets'));
change($admin, $page, ['robots' => 'noindex, follow']);
check('"noindex" keeps it out', !isIndexed($page) && !$finds('trumpets'));
$run = shell_exec('php ' . escapeshellarg("$directory/cli/joomla.php") . ' finder:index --no-interaction 2>&1');
check('also of a new index', !isIndexed($page), (string) $run);
change($admin, $page, ['robots' => '']);
check('and back again', $finds('trumpets'));

echo "A new index\n";
sql('DELETE FROM #__finder_links');
save($admin, 0, ['title' => 'Damaged', 'alias' => 'damaged']);
$damaged = newest();
sql('UPDATE ' . TABLE . " SET content = '{\"broken' WHERE id = ?", [$damaged]);
$run = shell_exec('php ' . escapeshellarg("$directory/cli/joomla.php") . ' finder:index --no-interaction 2>&1');
check('it has the pages that existed before, without a damaged one', isIndexed($page)
    && !isIndexed($damaged) && $finds('trumpets') && !has((string) $run, 'rror'), (string) $run);

echo "Deleting\n";
act($admin, 'trash', $page);
check('a page in the trash is not found', !$finds('trumpets'));
act($admin, 'delete', $page);
check('a deleted one is gone', !isIndexed($page));
act($admin, 'trash', $damaged);
act($admin, 'delete', $damaged);
check('', true);
