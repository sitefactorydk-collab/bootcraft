<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\EditorSchema;
use Sitefactory\SFPageBuilder\Elements\Registry;

final class EditorSchemaTest extends TestCase
{
    public function testItDescribesEveryElementAndSetting(): void
    {
        $registry = Registry::builtIn();
        $registry->addDirectory(dirname(__DIR__) . '/fixtures/addon');
        $schema   = (new EditorSchema($registry))->toArray();
        $elements = array_column($schema['elements'], null, 'type');

        self::assertSame(array_keys($registry->all()), array_keys($elements));
        self::assertSame(['section'], $schema['root']);

        $settings = array_column($elements['example/notice']['settings'], null, 'name');

        self::assertSame(
            ['title', 'tone', 'padding', 'divider'],
            array_keys($settings)
        );
        self::assertSame([
            'name'        => 'padding',
            'type'        => 'integer',
            'title'       => 'Padding',
            'description' => "Space inside the border, on Bootstrap's scale.",
            'control'     => 'number',
            'responsive'  => true,
            'default'     => ['base' => 3],
            'min'         => 0,
            'max'         => 5,
        ], $settings['padding']);
        self::assertSame(100, $settings['title']['maxLength']);
    }

    public function testEveryTextCanBeTranslated(): void
    {
        $keys     = [];
        $schema   = (new EditorSchema(Registry::builtIn(), static function (string $key, string $text) use (&$keys) {
            $keys[$key] = $text;

            return strrev($text);
        }))->toArray();
        $elements = array_column($schema['elements'], null, 'type');

        self::assertSame('Heading', $keys['heading.title']);
        self::assertSame('Level', $keys['heading.settings.level.title']);
        self::assertSame('Heading 1', $keys['heading.settings.level.options.1']);
        self::assertSame(strrev('Heading'), $elements['heading']['title']);
        self::assertSame(strrev('Centre'), $elements['heading']['settings'][2]['options'][1]['title']);
    }
}
