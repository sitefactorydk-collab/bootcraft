<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Transfer;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\Design;
use Sitefactory\Bootcraft\Transfer\DesignMerge;
use Sitefactory\Bootcraft\Transfer\References;

final class DesignMergeTest extends TestCase
{
    public function testAnEmptySiteGetsEverything(): void
    {
        $file  = self::design(['brand' => ['Brand', '#111111']], ['head' => ['Headings', 'serif']]);
        $merge = DesignMerge::of(Design::empty(), $file, true);

        self::assertSame($file->toArray(), $merge->design->toArray());
        self::assertSame(['Brand', 'Headings'], $merge->added);
        self::assertSame('brand', $merge->idOf(References::COLOR, 'brand'));
        self::assertSame('head', $merge->idOf(References::FONT, 'head'));
    }

    public function testTheOriginalLookAddsWhatIsDifferent(): void
    {
        $site  = self::design(['brand' => ['Brand', '#222222']]);
        $file  = self::design(['brand' => ['Brand', '#111111']]);
        $merge = DesignMerge::of($site, $file, true);

        self::assertSame('brand-2', $merge->idOf(References::COLOR, 'brand'));
        self::assertSame(['Brand 2'], $merge->added);
        self::assertSame('#222222', $merge->design->colors[0]['value']);
        self::assertSame('#111111', $merge->design->colors[1]['value']);

        // Importing the same file again adds nothing.
        $again = DesignMerge::of($merge->design, $file, true);
        self::assertSame([], $again->added);
        self::assertSame('brand-2', $again->idOf(References::COLOR, 'brand'));
    }

    public function testTheSameColourWithAnotherIdIsUsed(): void
    {
        $merge = DesignMerge::of(
            self::design(['x1' => ['Main', '#ABCDEF']]),
            self::design(['brand' => ['Brand', '#abcdef']]),
            true
        );

        self::assertSame([], $merge->added);
        self::assertSame('x1', $merge->idOf(References::COLOR, 'brand'));
    }

    public function testTheLookOfTheSiteGoesByIdAndThenByName(): void
    {
        $site  = self::design(['brand' => ['Main', '#222222'], 'x1' => ['accent', '#333333']]);
        $file  = self::design([
            'brand' => ['Brand', '#111111'], 'a' => ['Accent', '#444444'], 'n' => ['New', '#555555'],
        ]);
        $merge = DesignMerge::of($site, $file, false);

        self::assertSame('brand', $merge->idOf(References::COLOR, 'brand'));
        self::assertSame('x1', $merge->idOf(References::COLOR, 'a'));
        self::assertSame('n', $merge->idOf(References::COLOR, 'n'));
        self::assertSame(['New'], $merge->added);
    }

    public function testAColourThatNobodyHasIsRemoved(): void
    {
        $merge = DesignMerge::of(self::design(['brand' => ['Brand', '#222222']]), Design::empty(), true);

        self::assertSame('', $merge->idOf(References::COLOR, 'brand'));
    }

    /**
     * @param array<string, array{string, string}> $colors Id => name and value.
     * @param array<string, array{string, string}> $fonts  Id => name and kind.
     */
    private static function design(array $colors, array $fonts = []): Design
    {
        $entries = static fn (array $all, string $key): array => array_map(
            static fn (string $id, array $entry): array => ['id' => $id, 'title' => $entry[0], $key => $entry[1]],
            array_keys($all),
            $all
        );

        return Design::fromJson(json_encode(
            ['colors' => $entries($colors, 'value'), 'fonts' => $entries($fonts, 'stack')],
            JSON_THROW_ON_ERROR
        ));
    }
}
