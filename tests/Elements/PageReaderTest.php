<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\InvalidPage;
use Sitefactory\SFPageBuilder\Elements\PageReader;
use Sitefactory\SFPageBuilder\Elements\Problem;
use Sitefactory\SFPageBuilder\Elements\Registry;

final class PageReaderTest extends TestCase
{
    /**
     * @dataProvider invalidPages
     */
    public function testInvalidPagesAreRejected(string $file): void
    {
        $case = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        $json = json_encode($case['page'], JSON_THROW_ON_ERROR);

        self::assertSame($case['expected'], self::problems($json));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPages(): iterable
    {
        foreach (glob(dirname(__DIR__) . '/fixtures/invalid-pages/*.json') ?: [] as $file) {
            yield basename($file, '.json') => [$file];
        }
    }

    public function testBrokenJsonIsRejected(): void
    {
        self::assertSame(['(page) invalid_json'], self::problems('{"schemaVersion": 1,'));
        self::assertSame(['(page) invalid_json'], self::problems("{\"schemaVersion\": 1, \"root\": [\"\xff\"]}"));
        self::assertSame(['(page) invalid_json'], self::problems(str_repeat('[', 100) . str_repeat(']', 100)));
        self::assertSame(['(page) invalid_structure'], self::problems('null'));
    }

    public function testVeryLargePagesAreRejected(): void
    {
        self::assertSame(['(page) too_large'], self::problems(str_repeat(' ', 5_000_001)));

        $sections = [];

        for ($i = 0; $i <= 5000; $i++) {
            $sections[] = self::element("s$i", 'section');
        }

        self::assertSame(['/root too_many_elements'], self::problems(self::page($sections)));
    }

    public function testDeepNestingIsRejected(): void
    {
        $build = static function (int $levels): string {
            $children = [];

            for ($i = $levels; $i > 0; $i--) {
                $type     = $i === 1 ? 'section' : ($i % 2 === 0 ? 'row' : 'column');
                $children = [self::element("e$i", $type, $children)];
            }

            return self::page($children);
        };

        self::assertSame([], self::problems($build(20)));
        self::assertSame(['too_deep'], array_map(
            static fn (string $problem): string => explode(' ', $problem)[1],
            self::problems($build(21))
        ));
    }

    public function testTheNumberOfReportedProblemsIsLimited(): void
    {
        self::assertCount(100, self::problems(self::page(array_fill(0, 300, 'x'))));
    }

    public function testMissingSettingsGetTheirDefaultAndAreStored(): void
    {
        $page = (new PageReader(Registry::builtIn()))->read(self::page([
            self::element('s', 'section', [self::element('b', 'button')]),
        ]));

        self::assertSame(
            '{"schemaVersion":1,"root":[{"id":"s","type":"section","version":1,"props":{"container":"fixed"},'
            . '"children":[{"id":"b","type":"button","version":1,"props":{"label":"","link":{"url":"","newTab":false},'
            . '"color":"primary","style":"solid","size":"medium"},"children":[]}]}]}',
            $page->toJson()
        );
    }

    /**
     * @dataProvider samplePages
     */
    public function testReadingAndWritingAgainChangesNothing(string $file): void
    {
        $reader = new PageReader(Registry::builtIn());
        $once   = $reader->read((string) file_get_contents($file))->toJson();

        self::assertSame($once, $reader->read($once)->toJson());
        self::assertSame($once, $reader->readStored($once)->toJson());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function samplePages(): iterable
    {
        foreach (glob(dirname(__DIR__) . '/fixtures/pages/*.json') ?: [] as $file) {
            yield basename($file, '.json') => [$file];
        }
    }

    public function testStoredPagesKeepElementsOfMissingAddOns(): void
    {
        $missing            = self::element('x', 'vendor/faq', [self::element('y', 'vendor/question')]);
        $missing['props']   = ['anything' => ['goes' => '<script>']];
        $newer              = self::element('n', 'heading');
        $newer['version']   = 99;
        $json               = self::page([self::element('s', 'section', [$missing, $newer])]);
        $reader             = new PageReader(Registry::builtIn());
        $page               = $reader->readStored($json);

        self::assertSame(['heading', 'vendor/faq'], $page->unavailableTypes());
        self::assertEquals(
            json_decode($json)->root[0]->children,
            json_decode($page->toJson())->root[0]->children
        );

        self::assertSame(
            ['/root/0/children/0/type unknown_type', '/root/0/children/1/version version_too_new'],
            self::problems($json)
        );
    }

    public function testStoredPagesAreCheckedOtherwise(): void
    {
        $heading          = self::element('h', 'heading');
        $heading['props'] = ['level' => 9];

        $this->expectException(InvalidPage::class);
        $this->expectExceptionMessage('/root/0/children/0/props/level: Level must be one of: 1, 2, 3, 4, 5, 6');
        (new PageReader(Registry::builtIn()))->readStored(self::page([self::element('s', 'section', [$heading])]));
    }

    /**
     * @return string[] "path code" of every problem.
     */
    private static function problems(string $json): array
    {
        try {
            (new PageReader(Registry::builtIn()))->read($json);
        } catch (InvalidPage $e) {
            return array_map(
                static fn (Problem $problem): string => ($problem->path ?: '(page)') . ' ' . $problem->code,
                $e->problems
            );
        }

        return [];
    }

    /**
     * @param mixed[] $children
     *
     * @return array<string, mixed>
     */
    private static function element(string $id, string $type, array $children = []): array
    {
        return ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) [], 'children' => $children];
    }

    /**
     * @param mixed[] $root
     */
    private static function page(array $root): string
    {
        return json_encode(['schemaVersion' => 1, 'root' => $root], JSON_THROW_ON_ERROR);
    }
}
