<?php

/**
 * Tests export and import between two real websites: pages and saved sections with their files, colours, elements and
 * links. Also what must be refused: files that somebody has changed, and users without the permission.
 *
 * install-cycle.sh runs this. By hand, on test sites only. Both must be in the same database, the second one with the
 * prefix "o_", and the page builder must be installed on both:
 * php tests/joomla/transfer.php <site directory> <site address> <administrator password> <other directory>
 *     <other address>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

use Sitefactory\Bootcraft\Elements\CustomElement;

const TRANSFER = 'administrator/index.php?option=com_bootcraft&view=transfer';
const OTHER = 'o_bootcraft_pages';

spl_autoload_register(static function (string $class): void {
    $file = preg_replace('~^Sitefactory/Bootcraft/Elements/~', '', strtr($class, '\\', '/'));
    is_file(__DIR__ . "/../../packages/elements/src/$file.php")
        && require __DIR__ . "/../../packages/elements/src/$file.php";
});

/**
 * Downloads a file as the button on the screen does.
 *
 * @param int[] $pages
 * @param int[] $sections
 */
function export(Browser $browser, array $pages, array $sections = []): string
{
    return $browser->post(TRANSFER, [
        'task' => 'transfer.export', 'pages' => $pages, 'sections' => $sections, $browser->token(TRANSFER) => 1,
    ]);
}

function import(Browser $browser, string $zip, string $look = 'original', ?string $token = null): string
{
    $token ??= $browser->token(TRANSFER);
    $html    = $browser->upload(TRANSFER, ['task' => 'transfer.import', 'look' => $look, $token => 1], 'file', $zip);

    return implode("\n", array_map(
        static fn (array $message): string => implode("\n", reset($message) ?: []),
        json_decode(messages($html), true) ?? []
    ));
}

/**
 * @return array<string, string> Name => content.
 */
function unpackZip(string $zip): array
{
    $file = (string) tempnam(sys_get_temp_dir(), 'zip');
    file_put_contents($file, $zip);
    $archive = new ZipArchive();
    $found   = [];

    if ($archive->open($file) === true) {
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $found[$archive->getNameIndex($i)] = (string) $archive->getFromIndex($i);
        }
    }

    unlink($file);

    return $found;
}

/**
 * @param array<string, string> $files
 */
function packZip(array $files): string
{
    $file    = (string) tempnam(sys_get_temp_dir(), 'zip');
    $archive = new ZipArchive();
    $archive->open($file, ZipArchive::OVERWRITE);

    foreach ($files as $name => $content) {
        $archive->addFromString($name, $content);
    }

    $archive->close();
    $zip = (string) file_get_contents($file);
    unlink($file);

    return $zip;
}

/**
 * The same file with another list, or with other content.
 *
 * @param callable(array<string, mixed>): array<string, mixed> $change
 * @param array<string, string>                                $files
 */
function changed(string $zip, callable $change, array $files = []): string
{
    $all  = $files + unpackZip($zip);
    $list = json_decode($all['bootcraft.json'], true, 64, JSON_THROW_ON_ERROR);

    return packZip(['bootcraft.json' => json_encode($change($list), JSON_THROW_ON_ERROR)] + $all);
}

/**
 * What visitors get from a page: its HTML, and its styles. Addresses of the two websites and ids of pages differ.
 */
function look(Browser $visitor, int $id, string $address): string
{
    $html = $visitor->get("index.php?option=com_bootcraft&view=page&id=$id");
    preg_match('~<div class="com-bootcraft-page.*?(?=</main>)~s', $html, $content);
    preg_match_all('~<style[^>]*>([^<]*bootcraft[^<]*)</style>~', $html, $styles);

    return preg_replace(
        ['~' . preg_quote($address, '~') . '~', '~/page/\d+-~', '~\?[0-9a-f]{6,}~', '~--bootcraft-color-x:#111111;~'],
        ['', '/page/N-', '', ''],
        ($content[0] ?? 'no content') . implode("\n", $styles[1])
    );
}

function files(string $directory): array
{
    $found = [];

    foreach (['images', 'files'] as $folder) {
        if (!is_dir("$directory/$folder")) {
            continue;
        }

        $all = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator("$directory/$folder", FilesystemIterator::SKIP_DOTS)
        );

        foreach ($all as $file) {
            $found[] = substr((string) $file, strlen($directory) + 1);
        }
    }

    sort($found);

    return $found;
}

function picture(int $red): string
{
    $image = imagecreatetruecolor(40, 30);
    imagefill($image, 0, 0, imagecolorallocate($image, $red, 90, 120));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

function counts(): string
{
    return implode('/', array_map(
        static fn (string $table): string => (string) value("SELECT COUNT(*) FROM o_bootcraft_$table"),
        ['pages', 'sections', 'elements', 'settings']
    ));
}

[$directory, $address, $password]  = site($argv);
[, , , , $otherDirectory, $otherAddress] = $argv;

$admin        = new Browser($address);
$visitor      = new Browser($address);
$other        = new Browser($otherAddress);
$otherVisitor = new Browser($otherAddress);
$admin->logIn('admin', $password);
$other->logIn('admin', $password);

echo "A website with everything\n";
@mkdir("$directory/images/transfer/My Pictures", 0777, true);
file_put_contents("$directory/images/transfer/photo.png", picture(10));
file_put_contents("$directory/images/transfer/My Pictures/sea.png", picture(20));
file_put_contents("$directory/images/transfer/back.png", picture(30));
file_put_contents("$directory/images/transfer/raw.png", picture(40));
file_put_contents("$directory/images/transfer/flyer.pdf", "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

$token  = $admin->token(LIST_VIEW);
$design = [
    'colors' => [
        ['id' => 'brand', 'title' => 'Brand', 'value' => '#0b6b61'],
        ['id' => 'x', 'title' => 'Unused', 'value' => '#111111'],
    ],
    'fonts'  => [['id' => 'head', 'title' => 'Headings', 'stack' => 'serif', 'family' => '']],
];
$revision = (string) value("SELECT revision FROM #__bootcraft_settings WHERE name = 'design'");
$answer   = callTask($admin, 'design.save', $token, ['design' => json_encode($design), 'revision' => $revision]);
check('global colours are saved', $answer['success'], json_encode($answer));

$element = CustomElement::make('transfer-note', json_decode(json_encode([
    'title' => 'Transfer note', 'description' => 'A note.', 'settings' => [
        'text' => [
            'type' => 'text', 'title' => 'Text', 'description' => 'The text.', 'default' => 'Note', 'maxLength' => 90,
        ],
    ],
    'template' => ['tag' => 'p', 'classes' => ['custom-transfer-note'], 'content' => [['text' => 'text']]],
])), '.custom-transfer-note { color: #123456; }', '');
$elements = 'administrator/index.php?option=com_bootcraft&view=elements';
$admin->upload($elements, ['task' => 'element.import', $token => 1], 'file', $element->toJson());
$approve = static fn (Browser $browser, string $prefix): string => $browser->post($elements, [
    'task' => 'element.approve', 'name' => 'transfer-note', $browser->token($elements) => 1,
    'revision' => value("SELECT revision FROM {$prefix}bootcraft_elements WHERE type = 'custom/transfer-note'") ?? '',
]);
$approve($admin, '#__');
check('there is a custom element', value(
    "SELECT approved IS NOT NULL FROM #__bootcraft_elements WHERE type = 'custom/transfer-note'"
) === 1);

save($admin, 0, ['title' => 'Transfer B', 'alias' => 'transfer-b', 'content' => page(
    element('b1', 'heading', ['text' => 'Page B']),
    element('b2', 'custom/transfer-note', ['text' => 'Made <here>']),
    element('b3', 'html', ['code' => '<img src="images/transfer/raw.png" alt="Raw">'], [], 1)
)]);
$b = newest();
save($admin, 0, [
    'title' => 'Transfer A & "B"', 'alias' => 'transfer-a', 'metadesc' => 'About A', 'robots' => 'noindex, follow',
    'content' => page(
        ['styles' => [
            'textColor'       => ['base' => 'global:brand', 'md' => '#222222'],
            'fontFamily'      => ['base' => 'global:head'],
            'backgroundImage' => ['base' => 'images/transfer/back.png'],
        ]] + element('a1', 'heading', ['text' => 'Page A']),
        element('a2', 'image', [
            'image' => ['src' => 'images/transfer/photo.png', 'width' => 40, 'height' => 30], 'alt' => 'A photo',
            'link'  => ['url' => "index.php?option=com_bootcraft&view=page&id=$b:transfer-b#b1"],
        ]),
        element('a3', 'gallery', ['images' => [
            [
                'image' => ['src' => 'images/transfer/My%20Pictures/sea.png', 'width' => 40, 'height' => 30],
                'alt'   => 'Sea',
            ],
        ]]),
        element('a4', 'text', ['content' => '<p><a href="images/transfer/flyer.pdf#page=2">Flyer</a>'
            . ' <a href="index.php?option=com_content&amp;view=article&amp;id=1">Article</a>'
            . ' <a href="https://example.com/">Elsewhere</a></p>'])
    ),
]);
$a = newest();
check('there are two pages', $a > $b && column($a, 'title') === 'Transfer A & "B"'
    && has((string) column($a, 'content'), 'a4')
    && has((string) column($b, 'content'), 'b3'), (string) column($b, 'content'));
$answer = callTask($admin, 'library.add', $token, ['title' => 'Transfer section', 'content' => page(
    element('c1', 'image', ['image' => ['src' => 'images/transfer/photo.png'], 'alt' => 'Again'])
)]);
$section = (int) value('SELECT MAX(id) FROM #__bootcraft_sections');
check('and a saved section', $answer['success'], json_encode($answer));

echo "Export\n";
$html = $admin->post(LIST_VIEW, ['task' => 'transfer.choose', 'cid' => [$a, $b], $admin->token(LIST_VIEW) => 1]);
check('the button in the list leads to the screen with the pages', has(
    $html,
    'Transfer A &amp; ',
    'Transfer B',
    '5 images and other files',
    'index.php?option=com_content&amp;view=article&amp;id=1',
    'Transfer section'
), messages($html));
check('links to chosen pages and other websites are no problem', !has($html, 'https://example.com/')
    && !has($html, "id=$b:transfer-b"));
$zip   = export($admin, [$a, $b], [$section]);
$files = unpackZip($zip);
check('the download is a ZIP with a fitting name', has($admin->headers, 'application/zip', '.bootcraft.zip"')
    && count($files) === 1 + 2 + 1 + 1 + 5, implode(', ', array_keys($files)) . $admin->headers);
$list = json_decode($files['bootcraft.json'] ?? '{}', true);
check('it holds only the colours that are used', array_column($list['design']['colors'] ?? [], 'id') === ['brand']
    && count($list['design']['fonts'] ?? []) === 1);
check('no temporary file is left', glob("$directory/tmp/bootcraft*") === []);

echo "Import\n";
sql('DELETE FROM o_bootcraft_settings');
$before = files($otherDirectory);
$said   = import($other, $zip);
check('unknown elements become drafts first', has($said, 'Check and approve them', 'Transfer note')
    && counts() === '0/0/1/0' && files($otherDirectory) === $before, $said . counts());
$said = import($other, $zip);
check('the second try says the same', has($said, 'Check and approve them') && counts() === '0/0/1/0', $said);
$approve($other, 'o_');
$said = import($other, $zip);
check('after the approval, everything is imported', counts() === '2/1/1/1', $said . counts());
check('the message lists it, and the link to check', has(
    $said,
    'Transfer A &amp; &quot;B&quot;',
    'Transfer B',
    'Transfer section',
    'Brand',
    'index.php?option=com_content&amp;view=article&amp;id=1'
), $said);
$newA = (int) value('SELECT id FROM ' . OTHER . " WHERE alias = 'transfer-a'");
$newB = (int) value('SELECT id FROM ' . OTHER . " WHERE alias = 'transfer-b'");
$row  = sql('SELECT * FROM ' . OTHER . ' WHERE id = ?', [$newA])[0] ?? [];
check('the settings are kept, but the pages are not published', ($row['title'] ?? '') === 'Transfer A & "B"'
    && $row['metadesc'] === 'About A' && $row['robots'] === 'noindex, follow' && $row['published'] === 0);
check('the link leads to the new page', has(
    $row['content'] ?? '',
    "index.php?option=com_bootcraft&view=page&id=$newB#b1"
));
check('visitors cannot see them yet', $otherVisitor->get("index.php?option=com_bootcraft&view=page&id=$newA") !== ''
    && $otherVisitor->status === 404);

foreach ([$newA, $newB] as $id) {
    act($other, 'publish', $id);
}

foreach (['A' => [$a, $newA], 'B' => [$b, $newB]] as $name => [$old, $new]) {
    $original = look($visitor, $old, $address);
    $copy     = look($otherVisitor, $new, $otherAddress);
    $original = str_replace('My%20Pictures', 'My-Pictures', $original);
    $isSame   = strlen($original) > 200 && $original === $copy;
    check("page $name displays the same on both websites", $isSame, "$original\n\n$copy");
}

foreach (['photo.png', 'back.png', 'raw.png', 'flyer.pdf', 'My Pictures/sea.png'] as $name) {
    $new = "$otherDirectory/images/transfer/" . strtr($name, ' ', '-');
    check("$name is the same file", is_file($new) && md5_file($new) === md5_file("$directory/images/transfer/$name"));
}

$otherVisitor->get('images/transfer/My-Pictures/sea.png');
check('and visitors can load it', $otherVisitor->status === 200);
check('no temporary file is left', glob("$otherDirectory/tmp/bootcraft*") === []);
$stored = editorPage(openEditor($other, $newA));
check('the editor opens an imported page, and it can be saved', $stored !== ''
    && callTask($other, 'page.saveContent', $other->token(LIST_VIEW), [
        'id' => $newA, 'content' => $stored, 'revision' => hash('xxh128', $row['content']),
    ])['success']);
closePage($other, $newA);

echo "Import again\n";
$before = files($otherDirectory);
import($other, $zip);
check('nothing is replaced: there are new pages', counts() === '4/2/1/1'
    && (int) value('SELECT COUNT(*) FROM ' . OTHER . " WHERE alias LIKE 'transfer-a%'") === 2, counts());
check('the same files are not stored twice', files($otherDirectory) === $before);
$stored = (string) value('SELECT value FROM o_bootcraft_settings');
check('the same colours are not added twice', substr_count($stored, '"id"') === 2);

echo "Different files and colours with the same name\n";
file_put_contents("$otherDirectory/images/transfer/photo.png", picture(200));
sql("UPDATE o_bootcraft_settings SET value = REPLACE(value, '#0b6b61', '#ff0000'), revision = 'x'");
$said    = import($other, $zip, 'site');
$content = (string) value('SELECT content FROM ' . OTHER . " WHERE content LIKE '%a4%' ORDER BY id DESC LIMIT 1");
check('the look of this website uses its colour', has($content, '"global:brand"')
    && !has((string) value('SELECT value FROM o_bootcraft_settings'), '#0b6b61'), $said);
check('the other photo gets a new name', has($content, 'images/transfer/photo-2.png')
    && md5_file("$otherDirectory/images/transfer/photo.png") === md5(picture(200)));
$said    = import($other, $zip);
$content = (string) value('SELECT content FROM ' . OTHER . " WHERE content LIKE '%a4%' ORDER BY id DESC LIMIT 1");
check('the original look adds a colour', has($content, '"global:brand-2"')
    && has((string) value('SELECT value FROM o_bootcraft_settings'), '#ff0000', '#0b6b61', 'Brand 2'), $said);

echo "Unsafe files\n";
$state = counts();
$all   = files($otherDirectory);
$media = static function (string $address, string $content) use ($zip): string {
    return changed($zip, static function (array $list) use ($address): array {
        $list['media'][0]['address'] = $address;

        return $list;
    }, [json_decode(unpackZip($zip)['bootcraft.json'], true)['media'][0]['file'] => $content]);
};
$php   = "<?php echo 'owned';";
$tries = [
    'a PHP file'                     => [$media('images/shell.php', $php), 'does not accept the file'],
    'PHP with the name of an image'  => [$media('images/shell.png', $php), 'does not accept the file'],
    'a file with two endings'        => [$media('images/shell.php.png', picture(1)), 'does not accept the file'],
    'a file for Apache'              => [$media('images/.htaccess', 'Options +ExecCGI'), 'does not accept the file'],
    'HTML with the name of an image' => [$media('images/a.jpg', '<html><script>alert(1)</script>'), 'does not accept'],
    'an entry that leads out'        => [changed($zip, static fn (array $list): array => $list, [
        '../../../shell.php' => $php,
    ]), 'damaged'],
    'a page with a script'           => [changed($zip, static fn (array $list): array => $list, [
        'pages/1.json' => page(element('x', 'text', ['content' => '<p onclick="alert(1)">A</p>'])),
    ]), 'cannot be imported'],
    'a link with a script'           => [changed($zip, static fn (array $list): array => $list, [
        'pages/1.json' => page(element('x', 'button', ['link' => ['url' => 'javascript:alert(1)']])),
    ]), 'cannot be imported'],
    'an unknown element'             => [changed($zip, static fn (array $list): array => $list, [
        'pages/1.json' => page(element('x', 'vendor/<b>', [])),
    ]), 'which this website does not have'],
    'no ZIP'                         => [$php, 'not a file from an export'],
    'another ZIP'                    => [packZip(['readme.txt' => 'Hello']), 'not a file from an export'],
    'a newer version'                => [
        changed($zip, static fn (array $list): array => ['formatVersion' => 9] + $list), 'newer version',
    ],
];

foreach ($tries as $name => [$file, $expected]) {
    $said = import($other, $file);
    check("$name is refused, and nothing is imported", has($said, $expected, 'Nothing was imported')
        && counts() === $state && files($otherDirectory) === $all, $said . counts());
}

$out = import($other, $media('images/../../escape.png', picture(5)));
check('an address that leads out stays in the media manager', !is_file(dirname($otherDirectory) . '/escape.png')
    && !is_file("$otherDirectory/escape.png") && is_file("$otherDirectory/images/escape.png"), $out);
check('no temporary file is left', glob("$otherDirectory/tmp/bootcraft*") === []);
$said = import($other, changed($zip, static function (array $list): array {
    $list['pages'][0]['title'] = '<img src=x onerror=alert(1)>';

    return $list;
}));
check('markup in a title is shown as text', has($said, '&lt;img src=x onerror=alert(1)&gt;')
    && !has($said, '<img'), $said);
$state = counts();
$said  = import($other, $zip, 'original', 'none');
check('without the form token, nothing is imported', counts() === $state, $said);

echo "A large file\n";
// The second website has 64 MB of memory. Joomla needs the whole file in it.
ini_set('memory_limit', '-1');
$setLimit = static function (int $megabytes) use ($otherDirectory): void {
    sql("UPDATE o_extensions SET params = JSON_SET(params, '$.upload_maxsize', ?) WHERE element = 'com_media'", [
        $megabytes,
    ]);
    array_map('unlink', glob("$otherDirectory/administrator/cache/_system/*.php") ?: []);
};
$start = "\0\0\0\x18ftypmp42\0\0\0\0mp42isom\0\0\0\x08free" . pack('N', 60 * 1024 * 1024) . 'mdat';
file_put_contents("$directory/images/transfer/large.mp4", str_pad($start, 60 * 1024 * 1024, "\x55"));
save($admin, 0, ['title' => 'Large', 'content' => page(
    element('v1', 'video', ['source' => 'file', 'file' => ['src' => 'images/transfer/large.mp4'], 'title' => 'Large'])
)]);
$large = newest();
$file  = export($admin, [$large]);
$state = counts();
$setLimit(50);
$said = import($other, $file);
check('a file that is larger than Joomla allows is refused', has($said, 'larger than the media manager')
    && counts() === $state, $said);
$setLimit(100);
$said = import($other, $file);
check('so is one that does not fit into the memory', has($said, 'memory_limit', 'Nothing was imported')
    && counts() === $state && !is_file("$otherDirectory/images/transfer/large.mp4"), $said);
check('and nothing stays in the folder for temporary files', (glob("$otherDirectory/tmp/bootcraft*") ?: []) === []);
copy("$directory/images/transfer/large.mp4", "$otherDirectory/images/transfer/large.mp4");
$said = import($other, $file);
check('if the file is there already, the page is imported', has($said, 'Large') && counts() !== $state, $said);
$setLimit(10);
$state = counts();

echo "Permissions\n";
exec(sprintf(
    'php %s user:add --username=porter --name=Porter --password=%s --email=porter@example.test'
        . ' --usergroup=Manager -n 2>&1',
    escapeshellarg("$otherDirectory/cli/joomla.php"),
    escapeshellarg($password)
));
$porter = new Browser($otherAddress);
$porter->logIn('porter', $password);
$group = (int) value(
    "SELECT group_id FROM o_user_usergroup_map JOIN o_users ON id = user_id WHERE username = 'porter'"
);
$allow = static function (array $actions, array $media = []) use ($group, $otherDirectory): void {
    $rules = static fn (array $names): string => json_encode(
        array_map(static fn (int $value): array => [$group => $value], $names),
        JSON_FORCE_OBJECT
    );
    sql("UPDATE o_assets SET rules = ? WHERE name = 'com_bootcraft'", [$rules($actions + ['core.manage' => 1])]);
    sql("UPDATE o_assets SET rules = ? WHERE name = 'com_media'", [$rules($media)]);
};
$simple = changed($zip, static function (array $list): array {
    $list['pages'] = [$list['pages'][0]];

    return ['sections' => [], 'elements' => []] + $list;
}, []);
// Files that are not listed any more must not be in it.
$parts  = unpackZip($simple);
$simple = packZip(array_diff_key($parts, ['pages/2.json' => 1, 'sections/1.json' => 1, 'elements/1.json' => 1]));

$allow(['core.create' => 0]);
check('without the permission to create, the screen has no import', !has($porter->get(TRANSFER), 'name="file"'));
$said = import($porter, $simple);
check('and the task refuses it', has($said, 'do not have the permission') && counts() === $state, $said);
$allow(['core.create' => 1, 'design.edit' => 1], ['core.create' => 0]);
$new  = changed($simple, static fn (array $list): array => $list, [
    json_decode($parts['bootcraft.json'], true)['media'][0]['file'] => picture(77),
]);
$said = import($porter, $new);
check('new files need the permission for media', has($said, 'to the media manager') && counts() === $state, $said);
file_put_contents("$otherDirectory/images/transfer/photo.png", picture(10));
$said = import($porter, $simple);
check('files that are there already do not', has($said, 'Transfer A') && counts() !== $state, $said);
$state = counts();
sql('DELETE FROM o_bootcraft_settings');
$allow(['core.create' => 1, 'design.edit' => 0], ['core.create' => 1]);
$said = import($porter, $simple);
check('the original look needs the permission for colours', has($said, 'new global colours or fonts'), $said);
$said    = import($porter, $simple, 'site');
$content = (string) value('SELECT content FROM ' . OTHER . ' ORDER BY id DESC LIMIT 1');
check('the look of the website does not, and the colour is left out', has($said, 'removed from the elements', 'Brand')
    && has($content, '#222222') && !has($content, 'global:'), $said . $content);
$state = counts();
$html  = changed($zip, static function (array $list): array {
    $list['pages'] = [$list['pages'][1]];

    return ['sections' => [], 'elements' => [], 'media' => [], 'design' => ['colors' => [], 'fonts' => []]] + $list;
});
$parts = unpackZip($html);
$html  = packZip(array_intersect_key($parts, ['bootcraft.json' => 1, 'pages/2.json' => 1]));
$allow(['core.create' => 1, 'html.edit' => 0], ['core.create' => 1]);
$said  = import($porter, $html);
check('raw HTML needs its own permission', has($said, 'cannot be imported') && counts() === $state, $said);
$allow(['core.create' => 1, 'core.edit' => 0, 'core.edit.own' => 0]);
$said = messages(export($porter, [$newA]));
check('pages that somebody may not edit cannot be exported', has($said, 'do not have the permission to edit'), $said);
$allow(['core.create' => 1, 'core.edit' => 1], ['core.manage' => 0]);
$files = unpackZip(export($porter, [$newA]));
check('without access to the media manager, files are not in the export', isset($files['pages/1.json'])
    && preg_grep('~^media/~', array_keys($files)) === [], implode(', ', array_keys($files)));

echo "Nothing else of the website can be exported\n";
file_put_contents("$directory/images/transfer/secret.php", $php);
save($admin, 0, ['title' => 'Curious', 'content' => page(
    element('d1', 'image', ['image' => ['src' => 'configuration.php'], 'alt' => 'x']),
    element('d2', 'image', ['image' => ['src' => 'images/../configuration.php'], 'alt' => 'x']),
    element('d3', 'image', ['image' => ['src' => 'images/%2e%2e/configuration.php'], 'alt' => 'x']),
    element('d4', 'image', ['image' => ['src' => 'images/transfer/secret.php'], 'alt' => 'x']),
    element('d5', 'button', ['label' => 'x', 'link' => ['url' => 'administrator/logs/error.php']])
)]);
$curious = newest();
$stored = (string) column($curious, 'content');
check('there is a page that refers to other files', has($stored, 'd1', 'd2', 'd3', 'd4', 'd5'));
$zip     = export($admin, [$curious]);
check(
    'only the page and the list are in it',
    array_keys(unpackZip($zip)) === ['pages/1.json', 'bootcraft.json'],
    implode(', ', array_keys(unpackZip($zip)))
);
$html = $admin->get(TRANSFER . "&pages=$curious");
check('the screen lists what is not included', has(
    $html,
    'will not be in the export',
    'images/transfer/secret.php',
    'administrator/logs/error.php'
), implode(', ', array_map(strip_tags(...), preg_grep('/break/', explode("\n", $html)))));
$said = messages(export($admin, []));
check('something has to be chosen', has($said, 'Choose at least one'), $said);

// The other tests expect a site without any content.
foreach ([$a, $b, $curious, $large] as $id) {
    act($admin, 'trash', $id);
    act($admin, 'delete', $id);
}

callTask($admin, 'library.remove', $admin->token(LIST_VIEW), ['section' => $section]);
sql("DELETE FROM #__bootcraft_elements WHERE type = 'custom/transfer-note'");
sql('DELETE FROM #__bootcraft_settings');
exec('rm -rf ' . escapeshellarg("$directory/images/transfer"));
check('', true);
