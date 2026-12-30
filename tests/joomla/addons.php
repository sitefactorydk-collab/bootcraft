<?php

/**
 * Tests add-ons on a real Joomla site: the one from the guide, the FAQ example, faulty ones, and what happens to pages
 * when an add-on is disabled, uninstalled or changed.
 *
 * install-cycle.sh runs this after ai.php. By hand, on a test site only, because it installs plugins and creates pages:
 * php tests/joomla/addons.php <site directory> <site address> <administrator password> <ZIP of the FAQ>
 *
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';
require __DIR__ . '/app.php';

const GUIDE = __DIR__ . '/../../docs/add-ons.md';

/**
 * The files in a part of the guide: a name in bold, and the code below it.
 *
 * @return array<string, string> Path => content.
 */
function guideFiles(string $text): array
{
    preg_match_all('/^\*\*`([^`]+)`\*\*\n\n```\w+\n(.*?)^```$/ms', $text, $matches);

    return array_combine($matches[1], $matches[2]);
}

/**
 * @param array<string, string> $files
 */
function zip(array $files): string
{
    $path = sys_get_temp_dir() . '/sfpb-addon-' . bin2hex(random_bytes(5)) . '.zip';
    $zip  = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE);

    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }

    $zip->close();

    return $path;
}

function joomla(string ...$arguments): string
{
    global $directory;

    $command = implode(' ', array_map('escapeshellarg', ["$directory/cli/joomla.php", ...$arguments]));
    exec("php $command -n 2>&1", $lines);

    return implode("\n", $lines);
}

function install(string $zip): void
{
    // Joomla 6 caches language files by their time in whole seconds.
    sleep(1);
    $output = joomla('extension:install', "--path=$zip");

    if (!str_contains($output, 'installed successfully')) {
        check('the add-on is installed', false, $output);
    }

    clearCache();
    // The web server only looks every two seconds whether PHP files have changed, and this was another process.
    sleep(3);
}

function addOnId(string $name): int
{
    return (int) value('SELECT extension_id FROM #__extensions WHERE folder = ? AND element = ?', [
        'sfpagebuilder', $name,
    ]);
}

function enable(string $name, bool $enabled): void
{
    sql('UPDATE #__extensions SET enabled = ? WHERE extension_id = ?', [(int) $enabled, addOnId($name)]);
    clearCache();
}

/**
 * A data-only add-on for tests.
 *
 * @param array<string, string> $files
 */
function addOn(string $name, array $files): string
{
    $folders = array_unique(array_map(
        static fn (string $path): string => explode('/', $path)[0],
        array_keys($files)
    ));
    $list    = implode('', array_map(
        static fn (string $folder): string => "<folder plugin=\"$name\">$folder</folder>",
        $folders
    ));

    return zip($files + ["$name.xml" => '<?xml version="1.0"?><extension type="plugin" group="sfpagebuilder"'
        . " method=\"upgrade\"><name>$name</name><version>1.0.0</version>"
        . "<namespace path=\"src\">Test\\Plugin\\SFPageBuilder\\$name</namespace><files>$list</files></extension>"]);
}

/**
 * @param array<string, mixed> $changes
 */
function definition(string $type, array $changes = []): string
{
    return (string) json_encode($changes + [
        'type' => $type, 'version' => 1, 'title' => 'Test', 'description' => 'An element for tests.',
        'group' => 'content', 'children' => [],
        'settings' => ['text' => [
            'type' => 'text', 'title' => 'Text', 'description' => 'The text.', 'maxLength' => 50,
            'default' => 'Default',
        ]],
        'template' => ['tag' => 'p', 'content' => [['text' => 'text']]],
    ]);
}

function provider(string $name): string
{
    return "<?php
        use Joomla\\CMS\\Extension\\PluginInterface;
        use Joomla\\DI\\Container;
        use Joomla\\DI\\ServiceProviderInterface;
        return new class () implements ServiceProviderInterface {
            public function register(Container \$container): void
            {
                \$container->set(PluginInterface::class, fn () => new \\Test\\Plugin\\SFPageBuilder\\$name\\Main([]));
            }
        };";
}

[$directory, $address, $password] = site($argv);
$faqZip = $argv[4] ?? '';

$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);

$view = static fn (int $id): string => $visitor->get("index.php?option=com_sfpagebuilder&view=page&id=$id");
/** Makes a published page and gives its id. */
$make = static function (string $title, string $content) use ($admin): int {
    save($admin, 0, ['title' => $title, 'content' => $content]);

    return newest();
};
/** The types of element that the editor offers. */
$offered = static function (int $id) use ($admin): array {
    preg_match_all('/"type":"([a-z0-9]+\\\\?\/[a-z0-9-]+)","version"/', openEditor($admin, $id), $matches);
    closePage($admin, $id);

    return array_map('stripslashes', $matches[1]);
};

echo "The add-on from the guide\n";
$guide  = (string) file_get_contents(GUIDE);
$simple = guideFiles(strstr($guide, '## 3. ', true));
$full   = guideFiles($guide);
check('the guide has all files', count($simple) === 4 && count($full) === 7, implode(', ', array_keys($full)));

$plain = $make('Plain', page(element('h1', 'heading', ['text' => 'Plain page'])));
install(zip($simple));
check('Joomla installs it switched off', addOnId('hours') > 0 && !in_array('example/hours', $offered($plain), true));
enable('hours', true);
check('after enabling it, the editor offers the element', in_array('example/hours', $offered($plain), true));
check('the page list reports nothing', !has($admin->get(LIST_VIEW), 'add-on'));

$days  = [
    ['name' => 'Monday', 'weekday' => 'Mo', 'hours' => '09:00 - 17:00'],
    ['name' => 'Sunday', 'weekday' => 'Su', 'hours' => 'Closed <b>'],
];
$hours = $make('Hours', page(element('e1', 'example/hours', ['days' => $days, 'color' => '#ABCDEF'])));
$html  = $view($hours);
$body  = '<div class="example-hours" data-highlight="on" style="--example-hours-today:#abcdef;"><h3>Opening hours</h3>'
    . '<dl><div class="example-hours-day" data-weekday="Mo"><dt>Monday</dt><dd>09:00 - 17:00</dd></div>'
    . '<div class="example-hours-day" data-weekday="Su"><dt>Sunday</dt><dd>Closed &lt;b&gt;</dd></div></dl></div>';
check('visitors see it', $visitor->status === 200 && has($html, $body));
$hasStyle  = static fn (string $html, string $name): bool => preg_match(
    "~<link href=\"[^\"]*/media/plg_sfpagebuilder_$name\\.css\\?[^\"]+\"[^>]* rel=\"stylesheet\"~",
    $html
) === 1;
$hasScript = static fn (string $html, string $name): bool => preg_match(
    "~<script src=\"[^\"]*/media/plg_sfpagebuilder_$name\\.js\\?[^\"]+\" defer~",
    $html
) === 1;
check('with its style sheet and script', $hasStyle($html, 'hours/css/hours') && $hasScript($html, 'hours/js/hours'));
check('other pages do not load them', !has($view($plain), 'plg_sfpagebuilder_hours'));
$canvas = $visitor->get('index.php?option=com_sfpagebuilder&view=canvas&tmpl=component');
check('the preview gets the style sheet but not the script', $hasStyle($canvas, 'hours/css/hours')
    && !has($canvas, 'hours.js'));

install(zip($full));
$html = $view($hours);
check('the version with PHP adds data for search engines', has($html, $body . '<script type="application/ld+json">'
    . '{"@context":"https:\/\/schema.org","@type":"LocalBusiness","name":"SFPB test","openingHours":["Mo 09:00-17:00"]}'
    . '</script>'));
check('an update keeps it enabled', (int) value(
    'SELECT enabled FROM #__extensions WHERE extension_id = ?',
    [addOnId('hours')]
) === 1);

file_put_contents(
    "$directory/administrator/language/en-GB/plg_sfpagebuilder_hours.ini",
    'COM_SFPAGEBUILDER_ELEMENT_EXAMPLE_HOURS_SETTINGS_DAYS_ITEM_TITLE="Translated day"' . "\n"
);
check('its texts can be translated', has(openEditor($admin, $plain), '"title":"Translated day"'));
closePage($admin, $plain);
unlink("$directory/administrator/language/en-GB/plg_sfpagebuilder_hours.ini");

echo "The FAQ\n";
install($faqZip);
check('it is switched on by itself', in_array('example/faq', $offered($plain), true));
$question   = static fn (string $question, string $answer, array $more = []): array
    => ['question' => $question, 'answer' => $answer] + $more;
$categories = [
    ['title' => 'Before <1>', 'questions' => [
        $question('Æbler & ål?', '<p>Yes, <a href="/fish">fish</a> and <a href="index.php?option=com_sfpagebuilder&amp;'
            . "view=page&amp;id=$plain\">plain</a>.</p><blockquote><p>Really</p></blockquote>"),
        $question('Dogs?', '<p>On a lead.</p>', ['anchor' => 'dog']),
        $question('Hidden?', '<p>Hidden answer</p>', ['visible' => false]),
        $question('', '<p>No question</p>'),
    ]],
    ['title' => 'Empty', 'questions' => []],
    ['title' => 'Off', 'visible' => false, 'questions' => [$question('Off?', '<p>Off</p>')]],
    ['title' => '', 'questions' => [$question('</script><b>Dogs?', '<p>Again.</p>', ['anchor' => 'Dog']),
        $question('24?', '<p></p>')]],
];
$props = ['categories' => $categories, 'deepLinks' => true, 'columns' => ['base' => 1, 'md' => 3],
    'noResults' => 'Nothing'];
$faq   = $make('FAQ', page(element('f1', 'example/faq', $props), element('h1', 'heading', ['text' => 'Below'])));
$html  = $view($faq);
check('visitors see it, with style sheet and script', $visitor->status === 200
    && $hasStyle($html, 'examplefaq/css/faq') && $hasScript($html, 'examplefaq/js/faq')
    && has($html, '<h3 class="examplefaq-category">Before &lt;1&gt;</h3>', '>Æbler &amp; ål?</span>', 'Below</h2>'));
check('what is hidden or empty is left out', !has($html, 'Hidden answer') && !has($html, 'No question')
    && !has($html, '>Empty<') && !has($html, '>Off') && substr_count($html, 'class="examplefaq-card"') === 2);
check('the columns reach the style sheet', has($html, '--examplefaq-columns-sm:1;--examplefaq-columns-md:3;'));
preg_match_all('/<div class="examplefaq-item" id="([^"]+)"/', $html, $anchors);
$expected = ['aebler-aal', 'dog', 'dog-2', 'faq-24'];
check('deep links are readable and unique', $anchors[1] === $expected, json_encode($anchors[1]));
preg_match('~<script type="application/ld\+json">(\{[^<]*"FAQPage"[^<]*)</script>~', $html, $match);
$data    = json_decode($match[1] ?? '', true)['mainEntity'] ?? [];
$readable = parse_url($address, PHP_URL_PATH) . "/index.php/component/sfpagebuilder/page/$plain-plain";
check('search engines get the questions', array_column($data, 'name') === [
    'Æbler & ål?', 'Dogs?', '</script><b>Dogs?',
], json_encode($data));
check(
    'with complete addresses and allowed tags only',
    ($data[0]['acceptedAnswer']['text'] ?? '')
    === "<p>Yes, <a href=\"$address/fish\">fish</a> and <a href=\"$address$readable\">plain</a>.</p><p>Really</p>",
    json_encode($data[0] ?? null)
);
$off = page(element('f1', 'example/faq', ['deepLinks' => false, 'schema' => false, 'showSearch' => false] + $props));
saveContent($admin, $faq, $off);
$html = $view($faq);
check('every feature can be switched off', !has($html, 'FAQPage') && !has($html, 'id="dog"')
    && !has($html, 'examplefaq-input') && has($html, 'examplefaq-card'));
$two = page(element('f1', 'example/faq', $props), element('f2', 'example/faq', $props));
saveContent($admin, $faq, $two);
closePage($admin, $faq);
preg_match_all('/ id="([^"]+)"/', $view($faq), $ids);
check('two of them on one page share no id', count($ids[1]) > 20 && $ids[1] === array_unique($ids[1]));

echo "AI apps\n";
$allowed = value("SELECT JSON_EXTRACT(params, '$.ai_access') FROM #__extensions WHERE element = 'com_sfpagebuilder'"
    . " AND type = 'component'");
setAccess(1);
$app = new App("$address/" . API);
connect($app, $admin, 'pages:draft');
check('they find the elements of add-ons', array_diff(
    ['example/hours', 'example/faq'],
    array_column($app->use('list_elements')['elements'] ?? [], 'type')
) === []);
$details = $app->use('list_elements', ['types' => ['example/faq']])['elements'][0] ?? [];
$made    = $app->use('create_page', ['title' => 'FAQ by AI', 'elements' => [
    ['type' => 'section', 'children' => [['type' => 'example/faq', 'props' => $details['example']['props'] ?? []]]],
]]);
check('they learn how to use them', ($made['status'] ?? '') === 'unpublished', json_encode($made));
$preview = $app->use('preview_page', ['id' => $made['id'] ?? 0])['html'] ?? '';
check('and preview what visitors get', has($preview, 'examplefaq-card', '"@type":"FAQPage"'));
setAccess((int) trim((string) $allowed, '"'));

echo "Disabling and uninstalling\n";
$stored = (string) column($faq, 'content');
enable('examplefaq', false);
$html = $view($faq);
check('without the add-on, the page still works', $visitor->status === 200 && !has($html, 'examplefaq'));
$html = $admin->get("administrator/index.php?option=com_sfpagebuilder&task=page.edit&id=$faq");
check('the administrator is told', has($html, 'uses elements that are not available', 'example/faq'));
$answer = saveContent($admin, $faq, str_replace(',"children":[]}]}]', ',"children":[]},'
    . json_encode(element('h9', 'heading', ['text' => 'Added'])) . ']}]', $stored));
check('the page can be changed meanwhile', $answer['success'] && has($view($faq), 'Added</h2>'), json_encode($answer));
closePage($admin, $faq);
enable('examplefaq', true);
$html = $view($faq);
check('and the content is back after enabling it', has($html, 'Added</h2>')
    && substr_count($html, 'examplefaq-card"') === 4);
joomla('extension:remove', (string) addOnId('examplefaq'));
clearCache();
check('uninstalling removes its files', !is_dir("$directory/plugins/sfpagebuilder/examplefaq")
    && !is_dir("$directory/media/plg_sfpagebuilder_examplefaq"));
$html = $view($faq);
check('and leaves the page alone', $visitor->status === 200 && has($html, 'Added</h2>') && !has($html, 'examplefaq'));
install($faqZip);
check('the content is back after installing it again', substr_count($view($faq), 'examplefaq-card"') === 4);

echo "Faulty add-ons\n";
$throwing = '<?php namespace Test\Plugin\SFPageBuilder\thrower;
    use Sitefactory\SFPageBuilder\Renderer\{ElementContext, ElementOutput, OutputProvider};
    class Main extends \Joomla\CMS\Plugin\CMSPlugin implements OutputProvider {
        public function getOutput(string $type): ?ElementOutput {
            return new class extends ElementOutput {
                public function prepare(array $props, ElementContext $context): array {
                    if ($props["text"] !== "Default") { throw new \RuntimeException("Bad <i>text</i>"); }
                    return ["text" => "From PHP"] + $props;
                }
            };
        }
    }';
$faulty = [
    'broken'  => ['elements/a.json' => '{"type": "test/broken"', 'elements/b.json' => definition('test/good')],
    'clash'   => ['elements/a.json' => definition('example/faq'), 'elements/b.json' => definition('heading')],
    'empty'   => ['other/a.txt' => 'Nothing here'],
    'files'   => ['elements/a.json' => definition('test/files', ['assets' => ['scripts' => ['gone.js']]])],
    'syntax'  => [
        'elements/a.json' => definition('test/syntax'), 'services/provider.php' => provider('syntax'),
        'src/Main.php'    => '<?php namespace Test\Plugin\SFPageBuilder\syntax; class Main {',
    ],
    'thrower' => [
        'elements/a.json' => definition('test/thrower'), 'services/provider.php' => provider('thrower'),
        'src/Main.php'    => $throwing,
    ],
];

foreach ($faulty as $name => $files) {
    install(addOn($name, $files));
    enable($name, true);
}

$html = str_replace('\/', '/', messages($admin->get(LIST_VIEW)));

foreach (
    [
        'a file that is not JSON' => 'The add-on broken has a mistake: a.json: Syntax error',
        'a type that is taken'    => 'The add-on clash has a mistake: example/faq: this type exists already',
        'a missing vendor name'   => 'The add-on clash has a mistake: heading: the type needs a vendor name',
        'no elements'             => 'The add-on empty has a mistake: it has no folder',
        'a missing file'          => 'has a mistake: the file media/plg_sfpagebuilder_files/js/gone.js is missing.',
        'PHP with a syntax error' => 'The PHP code of the element test/syntax fails',
    ] as $what => $message
) {
    check("the administrator is told about $what", has($html, $message), $html);
}

$works = !has($html, 'examplefaq') && !has($html, 'hours') && !has($html, 'thrower');
check('nothing is reported that works', $works, $html);
$all  = page(...array_map(
    static fn (string $type): array => element(str_replace('/', '-', $type), $type, ['text' => "I am $type"]),
    ['test/good', 'test/files', 'test/syntax', 'test/thrower']
));
$bad  = $make('Faulty', $all);
$html = $view($bad);
check('their elements are shown as the template makes them', $visitor->status === 200 && has(
    $html,
    '<p>I am test/good</p>',
    '<p>I am test/files</p>',
    '<p>I am test/syntax</p>',
    '<p>I am test/thrower</p>'
) && !has($html, 'gone.js'));
check('visitors see nothing of the mistakes', !has($html, 'Bad') && !has($html, 'Main.php'));
check('other pages and elements work', has($view($hours), 'LocalBusiness') && has($view($faq), 'examplefaq-card'));
$html = $admin->get("administrator/index.php?option=com_sfpagebuilder&task=page.edit&id=$bad");
check('a mistake that depends on the content is shown at the page', has(
    str_replace('\/', '/', $html),
    'test/thrower fails, so visitors see the element without what this code adds: '
        . 'Bad &lt;i&gt;text&lt;/i&gt; (Main.php:'
), messages($html));
closePage($admin, $bad);
saveContent($admin, $bad, page(element('t1', 'test/thrower')));
closePage($admin, $bad);
check('PHP that works is used', has($view($bad), '<p>From PHP</p>'));
setRules('com_sfpagebuilder', ['core.manage' => [6 => 1]]);
$manager = new Browser($address);
$manager->logIn('manager', $password);
$html = $manager->get(LIST_VIEW);
check('users who cannot manage plugins are not bothered', $manager->status === 200 && has($html, 'Faulty')
    && !has($html, 'has a mistake'));
setRules('com_sfpagebuilder', []);

echo "An add-on that changes without a migration\n";
saveContent($admin, $bad, page(element('g1', 'test/good', ['text' => 'Saved before']), element('h1', 'heading', [
    'text' => 'Still here',
])));
closePage($admin, $bad);
$before = (string) column($bad, 'content');
$other  = ['label' => ['type' => 'boolean', 'title' => 'Other', 'description' => 'Other.', 'default' => true]];
$change = ['elements/b.json' => definition('test/good', ['settings' => $other, 'template' => ['tag' => 'p']])];
install(addOn('broken', $change));
unlink("$directory/plugins/sfpagebuilder/broken/elements/a.json");
$html = $view($bad);
check('does not break the page', $visitor->status === 200 && has($html, 'Still here</h2>')
    && !has($html, 'Saved before'));
$html = str_replace('\/', '/', $admin->get(
    "administrator/index.php?option=com_sfpagebuilder&task=page.edit&id=$bad"
));
check('is reported with the reason', has($html, 'test/good does not fit what was saved', 'has no such setting'));
$html = openEditor($admin, $bad);
check('the editor opens and keeps the element', editorPage($html) === $before && has($html, '"unavailable":["g1"]'));
$answer = saveContent($admin, $bad, str_replace('Still here', 'Changed', $before));
closePage($admin, $bad);
install(addOn('broken', ['elements/b.json' => definition('test/good')]));
check('and it returns with a correct version', $answer['success'] && has($view($bad), 'Saved before', 'Changed</h2>'));

foreach ([...array_keys($faulty), 'hours', 'examplefaq'] as $name) {
    joomla('extension:remove', (string) addOnId($name));
}

clearCache();
$left = value("SELECT COUNT(*) FROM #__extensions WHERE folder = 'sfpagebuilder'");
check('all add-ons can be uninstalled', (int) $left === 0);

check('', true);
