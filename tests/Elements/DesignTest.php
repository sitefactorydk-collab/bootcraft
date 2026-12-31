<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\Design;
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Problem;
use Sitefactory\Bootcraft\Elements\Setting\ListType;

final class DesignTest extends TestCase
{
    private const BRAND = ['id' => 'brand', 'title' => 'Brand', 'value' => '#0B6B61'];

    private const FONT = ['id' => 'headings', 'title' => 'Headings', 'stack' => 'serif', 'family' => 'Fira Sans'];

    public function testColoursAndFontsBecomeVariables(): void
    {
        $design = Design::fromJson((string) json_encode(['colors' => [self::BRAND], 'fonts' => [self::FONT]]));

        self::assertSame(
            ':root{--bootcraft-color-brand:#0b6b61;'
                . '--bootcraft-font-headings:"Fira Sans",' . Design::STACKS['serif'] . ';}',
            $design->css()
        );
        self::assertSame($design->toJson(), Design::fromJson($design->toJson())->toJson());
        self::assertSame('', Design::empty()->css());
        self::assertSame('', Design::fromJson('{}')->css());
        self::assertNotSame($design->revision(), Design::empty()->revision());
    }

    public function testEveryKindOfFontIsKnown(): void
    {
        $fonts = Design::settings()['fonts']->type;
        assert($fonts instanceof ListType);

        $kinds = array_column($fonts->settings['stack']->limits['options'], 'value');

        self::assertSame(array_keys(Design::STACKS), $kinds);
    }

    /**
     * @dataProvider mistakes
     */
    public function testMistakesAreRefused(string $json, string $path): void
    {
        try {
            Design::fromJson($json);
        } catch (InvalidPage $e) {
            $paths = array_map(static fn (Problem $problem): string => $problem->path, $e->problems);
            self::assertContains($path, $paths);

            return;
        }

        self::fail('It was accepted');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mistakes(): iterable
    {
        $colors = static fn (array ...$entries): string => (string) json_encode(['colors' => $entries]);
        $font   = static fn (array $changes): string => (string) json_encode(['fonts' => [$changes + self::FONT]]);

        yield 'no JSON'          => ['{', ''];
        yield 'unknown key'      => ['{"sizes":[]}', ''];
        yield 'no list'          => ['{"colors":"red"}', '/colors/0/id'];
        yield 'no id'            => [$colors(['title' => 'Brand', 'value' => '#0b6b61']), '/colors/0/id'];
        yield 'CSS in an id'     => [$colors(['id' => 'a:red;}'] + self::BRAND), '/colors/0/id'];
        yield 'id used twice'    => [$colors(self::BRAND, self::BRAND), '/colors/1/id'];
        yield 'no name'          => [$colors(['title' => ' '] + self::BRAND), '/colors/0/title'];
        yield 'no colour'        => [$colors(['value' => ''] + self::BRAND), '/colors/0/value'];
        yield 'a global colour'  => [$colors(['value' => 'global:brand'] + self::BRAND), '/colors/0/value'];
        yield 'CSS in a colour'  => [$colors(['value' => '#red;}</style>'] + self::BRAND), '/colors/0/value'];
        yield 'number as colour' => [$colors(['value' => 5] + self::BRAND), '/colors/0/value'];
        yield 'unknown setting'  => [$colors(['x' => 1] + self::BRAND), '/colors/0'];
        yield 'CSS in a font'    => [$font(['family' => 'A";}</style>']), '/fonts/0/family'];
        yield 'unknown kind'     => [$font(['stack' => 'comic']), '/fonts/0/stack'];
    }
}
