<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\Definition;
use Sitefactory\SFPageBuilder\Elements\InvalidDefinition;
use Sitefactory\SFPageBuilder\Elements\Setting\EmbedType;
use Sitefactory\SFPageBuilder\Elements\Setting\ImageType;

/**
 * Images, files, videos from elsewhere, and conditions with "any" in definitions.
 */
final class MediaSettingsTest extends TestCase
{
    private const IMG = ['tag' => 'img', 'source' => 'photo', 'attributes' => ['alt' => ['setting' => 'alt']]];

    private const VIDEO = ['tag' => 'video', 'source' => 'film', 'attributes' => ['controls' => true]];

    private const TRACK = ['tag' => 'track', 'source' => 'words'];

    /**
     * @dataProvider correct
     *
     * @param array<string, mixed> $node
     */
    public function testCorrectTemplates(array $node): void
    {
        self::assertSame('vendor/media', self::definition($node)->type);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function correct(): iterable
    {
        yield 'image'       => [self::IMG];
        yield 'decoration'  => [['attributes' => ['alt' => '']] + self::IMG];
        yield 'poster'      => [self::VIDEO + ['poster' => 'photo', 'content' => [self::TRACK]]];
        yield 'link'        => [['tag' => 'a', 'link' => 'photo', 'content' => [self::IMG]]];
        yield 'link: embed' => [['tag' => 'a', 'link' => 'clip', 'content' => [['text' => 'clip']]]];
        yield 'any'         => [['tag' => 'p', 'if' => ['any' => [
            ['setting' => 'photo'], [['setting' => 'film'], ['setting' => 'clip']],
        ]]]];
    }

    /**
     * @dataProvider mistakes
     *
     * @param array<string, mixed> $node
     */
    public function testMistakesAreRefused(array $node, string $message): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage($message);
        self::definition($node);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function mistakes(): iterable
    {
        yield 'no alt'           => [['attributes' => []] + self::IMG, 'img needs the attribute "alt"'];
        yield 'no source'        => [['tag' => 'img', 'attributes' => ['alt' => '']], '"source" is needed'];
        yield 'source elsewhere' => [['tag' => 'p', 'source' => 'photo'], '"source" is needed'];
        yield 'address as text'  => [['source' => 'alt'] + self::IMG, 'type that cannot be used'];
        yield 'src'              => [
            ['attributes' => ['alt' => '', 'src' => 'https://example.com/a.gif']] + self::IMG, 'the name src',
        ];
        yield 'onerror'          => [
            ['attributes' => ['alt' => '', 'onerror' => 'alert(1)']] + self::IMG, 'the name onerror',
        ];
        yield 'no controls'      => [['attributes' => []] + self::VIDEO, 'needs the attribute "controls"'];
        yield 'autoplay'         => [
            ['attributes' => ['controls' => true, 'autoplay' => true]] + self::VIDEO, 'the name autoplay',
        ];
        yield 'image as video'   => [['source' => 'photo'] + self::VIDEO, 'type that cannot be used'];
        yield 'words as video'   => [['source' => 'words'] + self::VIDEO, 'must accept "video"'];
        yield 'film as words'    => [
            self::VIDEO + ['content' => [['source' => 'film'] + self::TRACK]], 'must accept "captions"',
        ];
        yield 'track alone'      => [self::TRACK, 'can only contain the tag track'];
        yield 'text in a video'  => [
            self::VIDEO + ['content' => [['text' => 'alt']]], 'can only contain the tag track',
        ];
        yield 'video in a link'  => [
            ['tag' => 'a', 'link' => 'photo', 'content' => [self::VIDEO]], 'inside a link or a button',
        ];
        yield 'poster of image'  => [self::IMG + ['poster' => 'photo'], 'only the tag video'];
        yield 'iframe'           => [['tag' => 'iframe'], 'tag must be one of'];
        yield 'any: one'         => [
            ['tag' => 'p', 'if' => ['any' => [['setting' => 'photo']]]], 'at least two conditions',
        ];
        yield 'any: and more'    => [
            ['tag' => 'p', 'if' => ['any' => [], 'setting' => 'photo']], 'unknown keys: setting',
        ];
        yield 'any: wrong'       => [
            ['tag' => 'p', 'if' => ['any' => [['setting' => 'photo'], ['setting' => 'nope']]]], 'if/any/1/setting',
        ];
    }

    public function testMistakesInSettingsAreRefused(): void
    {
        $common = ['title' => 'T', 'description' => 'T'];

        foreach (
            [
                '"accept" must be one of'          => ['type' => 'file', 'accept' => 'php', 'default' => ['src' => '']],
                'needs: accept'                    => ['type' => 'file', 'default' => ['src' => '']],
                '"sameSite" must be true or false' => [
                    'type' => 'image', 'sameSite' => 'yes', 'default' => ['src' => ''],
                ],
                'unknown keys: sameSite'           => ['type' => 'color', 'sameSite' => true, 'default' => ''],
                'a file on the same site'          => [
                    'type' => 'image', 'sameSite' => true, 'default' => ['src' => 'https://example.com/a.jpg'],
                ],
            ] as $message => $setting
        ) {
            try {
                self::definition(self::IMG, ['wrong' => $setting + $common]);
                self::fail("Not refused: $message");
            } catch (InvalidDefinition $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testTheSizeOfAnImageIsCompleteOrLeftOut(): void
    {
        $type = new ImageType();
        $size = static fn (array $value): array => array_values($type->normalise($value));

        self::assertSame(['a.jpg', 6, 4], $size(['src' => 'a.jpg', 'height' => 4, 'width' => 6]));
        self::assertSame(['a.jpg', 0, 0], $size(['src' => 'a.jpg', 'width' => 6]));
        self::assertSame(['', 0, 0], $size(['src' => '', 'height' => 4, 'width' => 6]));
    }

    public function testPagesOfVideos(): void
    {
        self::assertSame('https://www.youtube.com/watch?v=M7lc1UVf-VE', EmbedType::page('youtube:M7lc1UVf-VE'));
        self::assertSame('https://vimeo.com/76979871', EmbedType::page('vimeo:76979871'));
        self::assertSame('https://vimeo.com/76979871/abcdef1234', EmbedType::page('vimeo:76979871:abcdef1234'));
        self::assertSame('', EmbedType::page('youtube:short'));
        self::assertSame('', EmbedType::page(''));
        self::assertSame('Vimeo', EmbedType::provider('vimeo:76979871'));
    }

    public function testAssistantsLearnAboutAny(): void
    {
        $setting = ['type' => 'boolean', 'title' => 'T', 'description' => 'T', 'default' => false, 'if' => ['any' => [
            ['setting' => 'photo'], [['setting' => 'film'], ['setting' => 'clip']],
        ]]];

        self::assertStringContainsString(
            'Only used if ("photo" is on or not empty or "film" is on or not empty and "clip" is on or not empty).',
            self::definition(self::IMG, ['more' => $setting])->settings['more']->jsonSchema()['description']
        );
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, mixed> $more
     */
    private static function definition(array $node, array $more = []): Definition
    {
        $common = ['title' => 'T', 'description' => 'T'];

        return Definition::fromArray([
            'type'     => 'vendor/media',
            'version'  => 1,
            'group'    => 'content',
            'children' => [],
            'settings' => [
                'photo' => ['type' => 'image', 'default' => ['src' => '']] + $common,
                'alt'   => ['type' => 'text', 'maxLength' => 9, 'default' => ''] + $common,
                'film'  => ['type' => 'file', 'accept' => 'video', 'default' => ['src' => '']] + $common,
                'words' => ['type' => 'file', 'accept' => 'captions', 'default' => ['src' => '']] + $common,
                'clip'  => ['type' => 'embed', 'default' => ''] + $common,
            ] + $more,
            'template' => ['tag' => 'div', 'content' => [$node]],
        ] + $common);
    }
}
