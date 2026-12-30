<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\Breakpoint;
use Sitefactory\SFPageBuilder\Elements\JsonSchema;
use Sitefactory\SFPageBuilder\Elements\Registry;
use Sitefactory\SFPageBuilder\Elements\Styles;

/**
 * tests/schema/check.mjs runs the exported schema against all sample pages with a real JSON Schema validator.
 */
final class JsonSchemaTest extends TestCase
{
    public function testEverythingInTheSchemaIsDescribed(): void
    {
        $registry = Registry::builtIn();
        $schema   = (new JsonSchema($registry))->page();

        self::assertCount(count($registry->all()) + count(Styles::builtIn()->all), $schema['$defs']);

        foreach ($schema['$defs'] as $type => $element) {
            self::assertNotSame('', $element['description']);

            if (str_starts_with($type, 'style:')) {
                self::assertSame(Breakpoint::ALL, array_keys($element['properties']));
                continue;
            }

            foreach ($element['properties'] + $element['properties']['props']['properties'] as $name => $property) {
                self::assertNotSame('', $property['description'] ?? '', "$type: $name");
            }
        }
    }

    public function testSettingsShowTheirDefaultLimitsAndExample(): void
    {
        $registry = Registry::builtIn();
        $settings = (new JsonSchema($registry))->settings($registry->get('heading'))['properties'];

        self::assertSame([1, 2, 3, 4, 5, 6], $settings['level']['enum']);
        self::assertSame(2, $settings['level']['default']);
        self::assertSame(500, $settings['text']['maxLength']);
        self::assertSame(['Welcome to our website'], $settings['text']['examples']);
        self::assertSame(['base'], $settings['align']['required']);
    }

    public function testAddOnsAppearWithoutExtraCode(): void
    {
        $registry = Registry::builtIn();
        $registry->addDirectory(dirname(__DIR__) . '/fixtures/addon');
        $schema = (new JsonSchema($registry))->page();

        self::assertSame('example/notice', $schema['$defs']['example.notice']['properties']['type']['const']);
        self::assertContains(
            ['$ref' => '#/$defs/example.notice'],
            $schema['$defs']['column']['properties']['children']['items']['anyOf']
        );
    }
}
