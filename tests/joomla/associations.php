<?php

/**
 * Tests pages in several languages: translations in the form and the list, copies for another language, the language
 * switcher, the links for search engines, Joomla's screen "Multilingual Associations", and export and import.
 *
 * install-cycle.sh runs this after languages.php. By hand, on a test site with Danish only:
 * php tests/joomla/associations.php <site directory> <site address> <administrator password>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

const LINKS = "SELECT COUNT(*) FROM #__associations WHERE context = 'com_bootcraft.item'";

/**
 * Makes the website multilingual, or back again.
 */
function setMultilingual(bool $isOn): void
{
    sql(
        "UPDATE #__extensions SET enabled = ? WHERE type = 'plugin' AND folder = 'system'"
            . " AND element = 'languagefilter'",
        [(int) $isOn]
    );
    sql("DELETE FROM #__languages WHERE lang_code = 'da-DK'");
    sql("DELETE FROM #__menu WHERE alias LIKE 'home-bootcraft-%'");
    sql("DELETE FROM #__modules WHERE title = 'Languages for the test'");
    sql('DELETE FROM #__modules_menu WHERE moduleid NOT IN (SELECT id FROM #__modules)');

    if ($isOn) {
        sql("INSERT INTO #__languages (asset_id, lang_code, title, title_native, sef, image, description, metadesc,"
            . " sitename, published, access, ordering)"
            . " VALUES (0, 'da-DK', 'Danish', 'Dansk', 'da', 'da_dk', '', '', '', 1, 1, 2)");

        foreach (['en-GB', 'da-DK'] as $language) {
            $home = sql("SELECT * FROM #__menu WHERE home = 1 AND client_id = 0 AND language = '*'")[0];
            $home = ['alias' => "home-bootcraft-$language", 'language' => $language, 'menutype' => 'home'] + $home;
            unset($home['id']);
            sql('INSERT INTO #__menu (`' . implode('`, `', array_keys($home)) . '`) VALUES ('
                . implode(', ', array_fill(0, count($home), '?')) . ')', array_values($home));
        }

        sql("INSERT INTO #__modules"
            . " (title, module, position, published, access, showtitle, params, client_id, language)"
            . " VALUES ('Languages for the test', 'mod_languages', 'sidebar-right', 1, 1, 0, '{}', 0, '*')");
        sql('INSERT INTO #__modules_menu (moduleid, menuid) SELECT MAX(id), 0 FROM #__modules');
    }

    clearCache();
}

/**
 * Sends the form of a page.
 *
 * @param array<string, mixed> $fields
 */
function sendForm(Browser $browser, int $id, string $task, array $fields): string
{
    $token = $browser->token("administrator/index.php?option=com_bootcraft&task=page.edit&id=$id");
    $html  = $browser->post("administrator/index.php?option=com_bootcraft&layout=edit&id=$id", [
        'jform' => $fields + [
            'id' => $id, 'title' => column($id, 'title'), 'alias' => column($id, 'alias'), 'published' => 1,
            'access' => 1, 'language' => column($id, 'language'),
        ],
        'task' => "page.$task", $token => 1,
    ]);

    return $html;
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);
$form = static function (int $id) use ($admin): string {
    $html = $admin->get("administrator/index.php?option=com_bootcraft&task=page.edit&id=$id");
    closePage($admin, $id);

    return $html;
};
$view = static fn (int $id, string $language): string
    => $visitor->get("index.php?option=com_bootcraft&view=page&id=$id&lang=$language");
$alternates = static function (string $html): array {
    preg_match_all('~<link href="([^"]+)" rel="alternate" hreflang="([^"]+)">~', $html, $found);

    return array_combine($found[2], $found[1]);
};

echo "Translations\n";
$count = countPages();
save($admin, 0, ['title' => 'About us', 'alias' => 'about', 'content' => page(
    element('h1', 'heading', ['text' => 'Welcome'])
)]);
$english = newest();
check('a website with one language has no fields for translations', !has($form($english), 'associations'));
check('and no column in the list', !has($admin->get(LIST_VIEW), 'Translations'));

setMultilingual(true);
check('the form of a page for all languages opens', has($form($english), 'jform[associations][da-DK]'));
sendForm($admin, $english, 'save', ['language' => 'en-GB']);
check('the page is English now', column($english, 'language') === 'en-GB');
$html = sendForm($admin, $english, 'save2copy', ['language' => 'da-DK', 'title' => 'Om os', 'alias' => 'about']);
$danish = newest();
closePage($admin, $danish);
check('"Save as Copy" makes a Danish page with the same content and alias', $danish > $english
    && column($danish, 'content') === column($english, 'content') && column($danish, 'language') === 'da-DK'
    && column($danish, 'alias') === 'about' && column($danish, 'title') === 'Om os', messages($html));
check('which is not published', column($danish, 'published') === 0);
check('and the original has not changed', column($english, 'title') === 'About us'
    && column($english, 'language') === 'en-GB');
$html = $form($english);
check('the form offers the Danish page', preg_match(
    '~jform\[associations\]\[da-DK\]".*?<option value="' . $danish . '"[^>]*>Om os~s',
    $html
) === 1);
check('but never the page itself', preg_match(
    '~jform\[associations\]\[[a-zA-Z-]+\]"(?:(?!</select>).)*?<option value="' . $english . '"~s',
    $html
) === 0);
$html = sendForm($admin, $english, 'save', ['associations' => ['da-DK' => $danish, 'en-GB' => '']]);
check('the form connects them', value(LINKS) === 2, messages($html));
check('the form of the other page shows it', preg_match(
    '~jform\[associations\]\[en-GB\]".*?<option value="' . $english . '" selected~s',
    $form($danish)
) === 1);
$html = $admin->get(LIST_VIEW);
check('the list shows it', has($html, 'Translations', 'Edit the translation of About us into da-DK'));
$html = sendForm($admin, $english, 'save', ['associations' => ['da-DK' => 999999, 'en-GB' => '']]);
check('a page that does not exist is refused', value(LINKS) === 2 && !has(messages($html), 'success'), messages($html));
closePage($admin, $english);

echo "Visitors\n";
check('a translation that is not published is not offered', $alternates($view($english, 'en')) === []);
act($admin, 'publish', $danish);
$html  = $view($english, 'en');
$found = $alternates($html);
check('search engines find both languages', isset($found['en-GB'], $found['da-DK']), json_encode($found));
$to = substr($found['da-DK'] ?? '', strlen($address) + 1);
check('the address leads to the Danish page', has($visitor->get($to), '<title>Om os', 'lang="da-dk"')
    && $visitor->status === 200, $to);
check('and the language switcher, too', preg_match(
    '~class="mod-languages.*?href="[^"]*' . preg_quote($to, '~') . '"~s',
    $html
) === 1, $to);
sql('UPDATE ' . TABLE . ' SET access = 3 WHERE id = ?', [$danish]);
check('a translation that the visitor may not see is not offered', $alternates($view($english, 'en')) === []);
sql('UPDATE ' . TABLE . ' SET access = 1 WHERE id = ?', [$danish]);

echo "Header and menu\n";
$insert = static function (string $title, string $language): void {
    sql("INSERT INTO #__bootcraft_parts"
        . " (title, kind, position, content, published, language, assignment, menu_items, created, modified)"
        . " VALUES (?, 'header', 'topbar', ?, 1, ?, 'all', '[]', NOW(), NOW())", [$title, page(
            element('h1', 'heading', ['text' => "Header $title"]),
            element('l1', 'logo'),
            element('m1', 'menu', ['menu' => 'home']),
            element('g1', 'languages')
        ), $language]);
};
$insert('everywhere', '*');
$insert('in Danish', 'da-DK');
$header = static function (string $html): string {
    return strstr(strstr($html, 'bootcraft-part') ?: '', 'site-grid', true) ?: '';
};
$html = $header($view($english, 'en'));
check('English pages have the header for everywhere', has($html, 'Header everywhere') && !has($html, 'in Danish'));
check('its logo leads to the English home page', preg_match(
    '~bootcraft-logo-link" href="[^"]*/en/?"~',
    $html
) === 1, $html);
preg_match('~<nav [^>]*aria-label="Main menu".*?</nav>~s', $html, $menu);
check('and the menu is English', substr_count($menu[0] ?? '', '<li class="bootcraft-menu-entry') === 1, $html);
check('the language switcher leads to the translation', preg_match(
    '~href="([^"]*)" lang="da-DK" hreflang="da-DK">Dansk</a>~',
    $html,
    $link
) === 1 && ltrim($link[1], '/') === $to, $html);
check('the current language is on its button', preg_match(
    '~aria-controls="bootcraft-p\d+-g1-languages"><span lang="en-GB">English~',
    $html
) === 1 && substr_count($html, 'aria-current="true"') === 1, $html);
$html = $header($view($danish, 'da'));
check('Danish pages have their own', has($html, 'Header in Danish') && !has($html, 'everywhere'), $html);
check('with a Danish home page and menu', preg_match('~bootcraft-logo-link" href="[^"]*/da/?"~', $html) === 1
    && preg_match('~bootcraft-menu-link" href="[^"]*/da/?"~', $html) === 1, $html);

foreach (['everywhere' => '/en', 'in Danish' => '/da'] as $title => $folder) {
    $id   = (int) value('SELECT id FROM #__bootcraft_parts WHERE title = ?', [$title]);
    $html = $admin->get(
        "administrator/index.php?option=com_bootcraft&task=part.edit&layout=builder&tmpl=component&id=$id"
    );
    $home = editorOptions($html)['navigation']['home'] ?? '';
    $own  = array_column(editorOptions($html)['tools']['languages'] ?? [], 'isCurrent', 'tag');
    check("and the languages of \"$title\"", $own === ['en-GB' => $folder === '/en', 'da-DK' => $folder === '/da']);
    check("the editor shows the menus of \"$title\"", str_ends_with(rtrim($home, '/'), $folder), $home);
}

sql('DELETE FROM #__bootcraft_parts');

echo "Joomla's own screen\n";
$screen = 'administrator/index.php?option=com_associations&view=associations';
$html   = $admin->get("$screen&itemtype=com_bootcraft.page&language=en-GB");
check('it lists pages', has($html, 'About us', 'Om os') && $admin->status === 200, messages($html));
$html = $admin->get('administrator/index.php?option=com_associations&task=association.edit&view=association&layout=edit'
    . "&itemtype=com_bootcraft.page&id=$english&target=" . rawurlencode("da-DK:$danish:edit"));
check('it opens both pages side by side', $admin->status === 200
    && has($html, 'id="reference-association"', "task=page.edit&amp;id=$english"), messages($html));
preg_match('~id="reference-association"[^>]*?src="([^"]+)"~s', $html, $match);
$html = $admin->get(ltrim(html_entity_decode($match[1] ?? ''), '/'));
check('the form in the frame stays in the frame', has($html, 'id="page-form"', 'tmpl=component&amp;id='));
closePage($admin, $english);
closePage($admin, $danish);

echo "Export and import\n";
$transfer = 'administrator/index.php?option=com_bootcraft&view=transfer';
$zip      = $admin->post($transfer, [
    'task' => 'transfer.export', 'pages' => [$english, $danish], $admin->token($transfer) => 1,
]);
$admin->upload($transfer, [
    'task' => 'transfer.import', 'look' => 'original', $admin->token($transfer) => 1,
], 'file', $zip);
$new = array_column(sql('SELECT id FROM ' . TABLE . ' WHERE id > ? ORDER BY id', [$danish]), 'id');
check('both pages are imported with their languages', count($new) === 2 && column($new[0], 'language') === 'en-GB'
    && column($new[1], 'language') === 'da-DK');
check('and are translations of each other', value(LINKS) === 4 && value(
    'SELECT COUNT(DISTINCT `key`) FROM #__associations WHERE id IN (?, ?)' . " AND context = 'com_bootcraft.item'",
    $new
) === 1);

echo "Changes\n";
$html = sendForm($admin, $danish, 'save', [
    'language' => 'en-GB', 'alias' => 'about-2', 'associations' => ['da-DK' => $danish, 'en-GB' => ''],
]);
check('a page cannot become its own translation', column($danish, 'language') === 'en-GB'
    && (int) value(LINKS . ' AND id = ?', [$danish]) === 0, messages($html));
$html = sendForm($admin, $new[1], 'save', ['associations' => ['en-GB' => $new[0], 'da-DK' => '']]);
act($admin, 'trash', $new[1]);
act($admin, 'delete', $new[1]);
check('deleting a page also deletes the connection', column($new[1], 'id') === null
    && (int) value(LINKS . ' AND id = ?', [$new[1]]) === 0);

foreach ([$english, $danish, $new[0]] as $id) {
    act($admin, 'trash', $id);
    act($admin, 'delete', $id);
}

sql("DELETE FROM #__associations WHERE context = 'com_bootcraft.item'");
setMultilingual(false);
check('everything is as before', countPages() === $count && has($visitor->get(''), '</html>')
    && $visitor->status === 200);
check('', true);
