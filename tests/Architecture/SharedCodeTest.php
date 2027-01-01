<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Nothing in packages/ may depend on a CMS, and the packages may only depend on each other in one direction.
 */
final class SharedCodeTest extends TestCase
{
    private const ROOT = 'Sitefactory\\Bootcraft\\';

    private const MAY_USE = [
        'elements' => [self::ROOT . 'Elements'],
        'renderer' => [self::ROOT . 'Renderer', self::ROOT . 'Elements'],
        'mcp'      => [self::ROOT . 'Mcp', self::ROOT . 'Renderer', self::ROOT . 'Elements'],
        'transfer' => [self::ROOT . 'Transfer', self::ROOT . 'Elements'],
    ];

    public function testPackagesUseOnlyPhpAndEachOther(): void
    {
        $packages = dirname(__DIR__, 2) . '/packages';
        $problems = [];
        $checked  = 0;

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($packages, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            $path    = str_replace('\\', '/', substr($file->getPathname(), strlen($packages) + 1));
            $content = (string) file_get_contents($file->getPathname());

            if (str_ends_with($path, '.md')) {
                continue;
            }

            $checked++;

            if (str_ends_with($path, '.php')) {
                $namespaces = self::MAY_USE[explode('/', $path)[0]] ?? [];
                $found      = SharedCodeScanner::scan($content, $namespaces);
            } else {
                $found = self::scanOther($content);
            }

            foreach ($found as $problem) {
                $problems[] = "packages/$path, $problem";
            }
        }

        self::assertGreaterThan(20, $checked);
        self::assertSame([], $problems);
    }

    /**
     * TypeScript, CSS and JSON. A script may only load files of its own package and GrapesJS, and may not use what a
     * CMS puts on the page.
     *
     * @return string[]
     */
    private static function scanOther(string $content): array
    {
        $names   = '/joomla|wordpress|com_bootcraft|\bwp\.|\bwindow\s*(?:as\b|\[)|\bglobalThis\b|\bdeclare\s/i';
        $imports = '/\b(?:from|import)\s*\(?\s*[\'"]([^\'"]+)[\'"]/';
        $found   = preg_match($names, $content, $match) ? $match : [];
        preg_match_all($imports, $content, $matches);

        foreach ($matches[1] as $source) {
            if (!preg_match('~^(?:\./[a-z-]+|grapesjs|grapesjs/dist/css/grapes\.min\.css)$~D', $source)) {
                $found[] = "import of $source";
            }
        }

        return $found;
    }

    public function testTheCheckFindsForbiddenScripts(): void
    {
        self::assertSame([], self::scanOther("import type { A } from './page';\nimport grapesjs from 'grapesjs';"));

        foreach (
            [
                "import { a } from '../../../joomla/editor/main';", "import a from 'jquery';", "import '../x';",
                "await import('/a.js');", 'wp.media();', '(window as Cms).editor;', 'declare const Cms: object;',
            ] as $code
        ) {
            self::assertNotSame([], self::scanOther($code), $code);
        }
    }

    /**
     * @dataProvider forbidden
     */
    public function testTheCheckFindsForbiddenCode(string $code, string $expected): void
    {
        $code  = "<?php\nnamespace Sitefactory\\Bootcraft\\Elements;\n$code";
        $found = SharedCodeScanner::scan($code, [self::ROOT . 'Elements']);

        self::assertStringContainsString($expected, implode("\n", $found));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function forbidden(): array
    {
        return [
            'Joomla import'        => ['use Joomla\CMS\Factory;', 'Joomla\CMS\Factory'],
            'Joomla full name'     => ['\Joomla\CMS\Factory::getApplication();', 'Joomla\CMS\Factory'],
            'old Joomla class'     => ['use JFactory;', 'JFactory'],
            'old Joomla full name' => ['\JFactory::getUser();', 'JFactory'],
            'Joomla guard'         => ["defined('_JEXEC') or die;", '_JEXEC'],
            'Joomla constant'      => ['$a = JPATH_ROOT;', 'JPATH_ROOT'],
            'Joomla type'          => ['function a(CMSApplication $b) {}', 'CMSApplication'],
            'Joomla table'         => ['$a = "SELECT * FROM #__content";', '#__content'],
            'WordPress function'   => ['$a = esc_html($b);', 'esc_html'],
            'WordPress full name'  => ['$a = \esc_html($b);', 'esc_html'],
            'WordPress constant'   => ['$a = ABSPATH;', 'ABSPATH'],
            'WordPress class'      => ['$a = new \WP_Query();', 'WP_Query'],
            'WordPress global'     => ['function a() { global $wpdb; }', 'global'],
            'our Joomla code'      => [
                'use Sitefactory\Bootcraft\Administrator\View\Pages\HtmlView;',
                'Administrator\View\Pages\HtmlView',
            ],
            'wrong direction'      => ['use Sitefactory\Bootcraft\Renderer\PageRenderer;', 'PageRenderer'],
            'another library'      => ['use Twig\Environment;', 'Twig\Environment'],
            'globals'              => ['$a = $GLOBALS["b"];', '$GLOBALS'],
            'request data'         => ['$a = $_GET["b"];', '$_GET'],
            'loading a file'       => ['require "a.php";', 'require'],
            'grouped import'       => ['use Joomla\CMS\{Factory, Uri};', 'Joomla\CMS'],
        ];
    }

    public function testTheCheckAcceptsOrdinaryCode(): void
    {
        $code = <<<'CODE'
            <?php
            namespace Sitefactory\Bootcraft\Elements;
            use DOMDocument as Document;
            use Sitefactory\Bootcraft\Elements\Setting\Setting;
            /** Joomla is only mentioned here. */
            final class Example
            {
                private const LIMIT = PHP_INT_MAX;
                public function run(?Setting $a, Registry|null $b): string
                {
                    $c = static fn (Document $d): int => strlen(json_encode($d, flags: JSON_THROW_ON_ERROR));
                    return $a instanceof Setting ? \trim((string) $c($a->name)) : "x{$b?->get('y')->type}";
                }
            }
            CODE;

        self::assertSame([], SharedCodeScanner::scan($code, [self::ROOT . 'Elements']));
    }
}
