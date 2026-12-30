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
use Sitefactory\SFPageBuilder\Elements\Node;
use Sitefactory\SFPageBuilder\Elements\Page;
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
            '{"schemaVersion":2,"root":[{"id":"s","type":"section","version":1,"props":{"container":"fixed"},'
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
        $once   = $reader->read((string) file_get_contents($file), mayUseHtml: true)->toJson();

        self::assertSame($once, $reader->read($once, mayUseHtml: true)->toJson());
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

    public function testElementsOfMissingAddOnsAreNotRewritten(): void
    {
        $element = '{"id":"x","type":"vendor/faq","version":1,'
            . '"props":{"a":{},"b":[],"c":{"0":"d","e":[{}]},"f":1.0},"children":[]}';
        $json    = '{"schemaVersion":2,"root":[{"id":"s","type":"section","version":1,"props":{"container":"fixed"},'
            . '"children":[' . $element . ']}]}';
        $reader  = new PageReader(Registry::builtIn());
        $stored  = $reader->readStored($json);

        self::assertStringContainsString('"props":{"a":{},"b":[],"c":{"0":"d","e":[{}]}', $stored->toJson());
        self::assertSame($stored->toJson(), $reader->read($stored->toJson(), $stored)->toJson());
    }

    public function testFormattedTextIsSavedAsItIsShown(): void
    {
        $page = static fn (string $html): string => self::page([
            self::element('s', 'section', [self::element('t', 'text', [], ['content' => $html])]),
        ]);
        $reader = new PageReader(Registry::builtIn());

        $saved = $reader->read($page('<a href="/x"><p>A</p></a>'));
        self::assertSame('<p><a href="/x">A</a></p>', $saved->root[0]->children[0]->props['content']);

        // Escaping makes a text longer. What is saved must fit too, or the page could not be opened again.
        self::assertSame([], self::problems($page(str_repeat("'", 16_000))));
        self::assertSame(
            ['/root/0/children/0/props/content invalid_value'],
            self::problems($page(str_repeat("'", 17_000)))
        );
    }

    /**
     * @return array{PageReader, Page, array<string, mixed>} A reader without the add-on, the saved page, its data.
     */
    private static function pageWithMissingAddOn(): array
    {
        $notice = self::element('n1', 'example/notice', [self::element('h1', 'heading')], ['title' => 'Kept']);
        $notice['version'] = 3;

        $data   = json_decode(self::page([
            self::element('s1', 'section', [$notice, self::element('t1', 'text')]),
            self::element('s2', 'section'),
        ]), true);
        $reader = new PageReader(Registry::builtIn());

        return [$reader, $reader->readStored((string) json_encode($data)), $data];
    }

    public function testPagesWithAMissingAddOnCanStillBeEdited(): void
    {
        [$reader, $before, $data] = self::pageWithMissingAddOn();

        // Another element is changed, the unknown one moves to another section, and its keys change their order.
        $data['root'][0]['children'][1]['props']['content'] = '<p>New</p>';
        $data['root'][1]['children'] = [array_reverse(array_shift($data['root'][0]['children']), true)];

        $page = $reader->read((string) json_encode($data), $before);

        self::assertSame(['example/notice'], $page->unavailableTypes());
        self::assertStringContainsString('"title":"Kept"', $page->toJson());
        self::assertStringContainsString('<p>New</p>', $page->toJson());

        // The page is complete again when the add-on is back.
        $registry = Registry::builtIn();
        $registry->addDirectory(dirname(__DIR__) . '/fixtures/addon');
        self::assertSame([], (new PageReader($registry))->readStored($page->toJson())->unavailableTypes());
    }

    /**
     * @dataProvider changesToMissingAddOns
     *
     * @param callable(array<string, mixed>): array<string, mixed> $change
     * @param string[]                                             $expected
     */
    public function testElementsOfMissingAddOnsCannotBeChangedOrAdded(callable $change, array $expected): void
    {
        [$reader, $before, $data] = self::pageWithMissingAddOn();

        try {
            $reader->read((string) json_encode($change($data)), $before);
            self::fail('The page was accepted');
        } catch (InvalidPage $e) {
            self::assertSame(
                $expected,
                array_map(static fn (Problem $problem): string => "$problem->path $problem->code", $e->problems)
            );
        }
    }

    /**
     * @return array<string, array{callable, string[]}>
     */
    public static function changesToMissingAddOns(): array
    {
        return [
            'a setting is changed' => [static function (array $data): array {
                $data['root'][0]['children'][0]['props']['title'] = 'Changed';

                return $data;
            }, ['/root/0/children/0/type unknown_type']],
            'something inside is changed' => [static function (array $data): array {
                $data['root'][0]['children'][0]['children'][0]['props']['text'] = 'Changed';

                return $data;
            }, ['/root/0/children/0/type unknown_type']],
            'it is copied' => [static function (array $data): array {
                $data['root'][1]['children'][0] = ['id' => 'n2'] + $data['root'][0]['children'][0];

                return $data;
            }, ['/root/1/children/0/type unknown_type']],
            'it is moved to a place of another kind' => [static function (array $data): array {
                $data['root'][] = array_shift($data['root'][0]['children']);

                return $data;
            }, ['/root/2/type unknown_type']],
            'an id from inside it is used again' => [static function (array $data): array {
                $data['root'][1]['children'][] = self::element('h1', 'heading');

                return $data;
            }, ['/root/1/children/0/id duplicate_id']],
        ];
    }

    public function testTheSiteFilterRunsOnNewAndChangedTextsOnly(): void
    {
        $reader = new PageReader(Registry::builtIn());
        $filter = static fn (string $text): string => strip_tags($text, '<p>') . '<script>alert(1)</script>';
        $text   = static fn (string $id, string $html): array
            => self::element($id, 'text', [], ['content' => $html]);
        $page   = static fn (array ...$texts): string => self::page([self::element('s1', 'section', $texts)]);

        $before = $reader->read($page($text('t1', '<p><b>Old</b></p>'), $text('t2', '<p><b>Old</b></p>')));
        $after  = $reader->read($page(
            $text('t1', '<p><b>Old</b></p>'),
            $text('t2', '<p><b>Changed</b></p>'),
            $text('t3', '<p><b>New</b></p>'),
            $text('t4', ''),
        ), $before, $filter);

        self::assertSame(
            ['<p><b>Old</b></p>', '<p>Changed</p>', '<p>New</p>', ''],
            array_map(static fn (Node $node): string => $node->props['content'], $after->root[0]->children)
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
     * @param mixed[]              $children
     * @param array<string, mixed> $props
     *
     * @return array<string, mixed>
     */
    private static function element(string $id, string $type, array $children = [], array $props = []): array
    {
        return ['id' => $id, 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => $children];
    }

    /**
     * @param mixed[] $root
     */
    private static function page(array $root): string
    {
        return json_encode(['schemaVersion' => 1, 'root' => $root], JSON_THROW_ON_ERROR);
    }
}
