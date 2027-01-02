<?php

/**
 * Gives the editor tests what only PHP knows. Input and output are JSON.
 *
 * Usage: php tests/editor/php.php schema
 *        php tests/editor/php.php render < pages.json   For each page, the HTML that visitors get.
 *        php tests/editor/php.php css < pages.json      For each page, the CSS of its styles.
 *        php tests/editor/php.php clean < texts.json    Each formatted text after cleaning.
 *        php tests/editor/php.php menu                  The entries of a menu, as the editor gets them.
 *        php tests/editor/php.php tools                 Search, login and languages, as the editor gets them.
 *        php tests/editor/php.php save < pages.json     Each page as it is stored.
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

use Sitefactory\Bootcraft\Elements\CustomElement;
use Sitefactory\Bootcraft\Elements\EditorSchema;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Elements\RichText;
use Sitefactory\Bootcraft\Mcp\ElementTools;
use Sitefactory\Bootcraft\Renderer\FieldValues;
use Sitefactory\Bootcraft\Renderer\MenuEntry;
use Sitefactory\Bootcraft\Renderer\Navigation;
use Sitefactory\Bootcraft\Renderer\PageRenderer;
use Sitefactory\Bootcraft\Tests\Renderer\SampleTools;

require __DIR__ . '/../../vendor/autoload.php';

$registry = Registry::builtIn();
$registry->addDirectory(__DIR__ . '/../fixtures/addon');
$registry->addDirectory(__DIR__ . '/../../examples/joomla/plg_bootcraft_examplefaq/elements');

// The example that AI assistants learn from.
preg_match('/```json\n(.*?)```/s', ElementTools::guide(), $match);
$example = json_decode($match[1], false, 64, JSON_THROW_ON_ERROR);
$registry->add(CustomElement::make($example->name, ElementTools::fromLists($example), $example->css, '')->definition);

// The same as in helpers.ts.
$fields = new class () implements FieldValues {
    public function field(string $name, bool $withLabel): string
    {
        return match ($name) {
            'opening-hours' => ($withLabel ? '<i>Opening hours:</i> ' : '') . '<span>9 &amp; <b>10</b></span>',
            'empty'         => $withLabel ? '' : ' ',
            default         => '',
        };
    }
};

// The editor gets these, too.
$navigation = new class () implements Navigation {
    public function menu(string $name): array
    {
        return $name !== 'mainmenu' ? [] : [
            new MenuEntry('Home', '/', isCurrent: true),
            new MenuEntry('A & <b> "c"', '/a?b=1&c=2', entries: [
                new MenuEntry('Team', '/team'),
                new MenuEntry('Only a title', entries: [new MenuEntry('Deep', '/deep', newTab: true)]),
            ]),
            new MenuEntry('More', entries: [new MenuEntry('Jobs', '/jobs')]),
            new MenuEntry('Text'),
            new MenuEntry('Not safe', 'javascript:x()'),
        ];
    }

    public function home(): string
    {
        return '/en/';
    }
};

$tools  = new SampleTools();
$task   = $argv[1] ?? '';
$reader = new PageReader($registry);
$pages  = new PageRenderer($registry, fields: $fields, navigation: $navigation, tools: $tools);
$read   = static fn (string $json): Page => $reader->read($json, mayUseHtml: true);
$stdin  = in_array($task, ['schema', 'menu', 'tools'], true) ? '[]' : (string) stream_get_contents(STDIN);
$input  = json_decode($stdin, true, 512, JSON_THROW_ON_ERROR);

$output = match ($task) {
    'schema' => (new EditorSchema($registry))->toArray(),
    'render' => array_map(static fn (string $json): string => $pages->render($read($json)), $input),
    'css'    => array_map(static fn (string $json): string => $pages->css($read($json)), $input),
    'clean'  => array_map(static fn (string $html): string => RichText::clean($html), $input),
    'menu'   => array_map(static fn (MenuEntry $one): array => $one->toArray(), $navigation->menu('mainmenu')),
    'tools'  => $tools->toArray(),
    'save'   => array_map(static fn (string $json): string => $read($json)->toJson(), $input),
};

echo json_encode($output, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
