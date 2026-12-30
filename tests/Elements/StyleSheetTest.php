<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Tests\Elements;

use PHPUnit\Framework\TestCase;
use Sitefactory\SFPageBuilder\Elements\InvalidDefinition;
use Sitefactory\SFPageBuilder\Elements\StyleSheet;

final class StyleSheetTest extends TestCase
{
    /**
     * @dataProvider harmless
     */
    public function testHarmlessCssPasses(string $css): void
    {
        StyleSheet::check($css, 'custom-x');
        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function harmless(): array
    {
        return self::named([
            '',
            '.custom-x { color: red }',
            '.custom-x{color:red;;margin:-1px +2px calc(1px - 2px) .5em !important}',
            '.custom-x-item + .custom-x-item > a:hover::before { content: "} body {" }',
            '.custom-x:not(.a > b):nth-child(2n+1) *, .custom-x_b[data-a="b" i] {}',
            '/* a */.custom-x/* b */ > /**/ b{/*c*/color/*d*/:red}',
            '@media (min-width: 5px) and (max-width: 9px) { @supports (display: grid) { .custom-x { gap: 1px } } }',
            '@keyframes custom-x-in { from, 50% { opacity: 0 } to { opacity: 1 } }',
            '.custom-x { grid-template-columns: [a] repeat(2, minmax(0, 1fr)) [b]; --own: var(--bs-body-color, #fff) }',
        ]);
    }

    /**
     * @dataProvider harmful
     */
    public function testEverythingElseIsRefused(string $css, string $reason): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageMatches("~$reason~");
        StyleSheet::check($css, 'custom-x');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function harmful(): array
    {
        $outside = 'must start with a class of the element';

        return self::named([
            // Reaching something else on the page
            ['body {}', $outside],
            ['.custom-xy {}', $outside],
            ['.custom-x, body {}', $outside],
            ['.custom-x ~ * {}', $outside],
            ['.custom-x + b {}', $outside],
            [':is(.custom-x, body) {}', $outside],
            ['body:has(.custom-x) {}', $outside],
            ['@media print { body {} }', $outside],
            ['body /*{}*/ .custom-x {}', $outside],
            ['.custom-x { color: red } } body {}', 'a } too many'],
            ['.custom-x { a: (;} body {}', 'not closed'],
            ['.custom-x { & ~ * {} }', 'nested'],
            ['.custom-x { a { color: red } }', 'Nested'],
            ['.custom-x::part(a) {}', 'not allowed in a selector'],
            ['--> .custom-x {}', 'not allowed in a selector'],
            ['@keyframes spin { from { top: 0 } }', 'must start with custom-x'],
            // Loading something
            ['.custom-x { background: url(x) }', 'must not load'],
            ['.custom-x { background: URL("x") }', 'must not load'],
            ['.custom-x { --a: image-set("x" 1x) }', 'must not load'],
            ['.custom-x { background: src("x") }', 'src.* is not allowed'],
            ['.custom-x { background: \75rl(x) }', 'backslashes'],
            ['@import "x";', '@import is not allowed'],
            ['@font-face {}', '@font-face is not allowed'],
            ['@media (a: url(x)) {}', 'must not load'],
            // Leaving the style tag
            ['</style><script>', 'character <'],
            ['.custom-x { content: "</style><script>" }', 'character <'],
            ['/* </style><script> */', 'character <'],
            // Unfinished
            ['.custom-x { color: red', 'missing'],
            ['@media print {', 'missing'],
            [".custom-x { content: \"a\n\" }", 'quotes'],
            ['.custom-x, {}', 'incomplete'],
            ['{}', 'incomplete'],
            [str_repeat(' ', StyleSheet::MAX_BYTES + 1), 'larger'],
        ]);
    }

    public function testMessagesNameTheLine(): void
    {
        $this->expectExceptionMessage('css, line 3: ');
        StyleSheet::check(".custom-x {\n  color: red;\n  background: url(x);\n}", 'custom-x');
    }

    /**
     * @param array<string|array{string, string}> $cases
     *
     * @return array<string, array<string>>
     */
    private static function named(array $cases): array
    {
        $cases = array_map(static fn (string|array $case): array => (array) $case, $cases);

        return array_combine(array_map(static fn (array $case): string => substr($case[0], 0, 60), $cases), $cases);
    }
}
