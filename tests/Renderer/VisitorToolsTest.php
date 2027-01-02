<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Tests\Renderer;

use PHPUnit\Framework\TestCase;
use Sitefactory\Bootcraft\Elements\Definition;
use Sitefactory\Bootcraft\Elements\InvalidDefinition;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Renderer\PageRenderer;

/**
 * The elements for searching, logging in and other languages.
 */
final class VisitorToolsTest extends TestCase
{
    public function testTheSearchIsSentAsTheCmsWantsIt(): void
    {
        $html = self::render('search');

        self::assertStringContainsString(
            '<form class="bootcraft-search" action="/find?a=1&amp;b=2" method="get" role="search"'
            . ' aria-label="The &amp; &lt;i&gt;search&lt;/i&gt;">'
            . '<input type="hidden" name="option" value="find"><input type="hidden" name="x&quot;y" value="&lt;b&gt;">'
            . '<label class="form-label visually-hidden" for="bootcraft-e1-query">',
            $html
        );
        self::assertMatchesRegularExpression('~<input class="form-control" name="q" id="bootcraft-e1-query"~', $html);
        self::assertStringContainsString('<button class="btn btn-primary" type="submit"><svg', $html);
        self::assertStringContainsString('</svg><span class="visually-hidden">The &amp; &lt;i&gt;search', $html);
    }

    public function testOwnTextsReplaceThoseOfTheCms(): void
    {
        $html = self::render('search', [
            'label' => 'Shop & more', 'showLabel' => true, 'icon' => '', 'buttonText' => 'Go',
        ]);

        self::assertStringContainsString('aria-label="Shop &amp; more"', $html);
        self::assertStringContainsString('<label class="form-label" for="bootcraft-e1-query">Shop &amp; more<', $html);
        self::assertStringContainsString('type="submit"><span>Go</span></button>', $html);
        self::assertStringNotContainsString('The &amp;', $html);
        self::assertStringContainsString('The &amp;', self::render('search', ['label' => ' ']));
    }

    public function testEveryLanguageIsWrittenInItself(): void
    {
        $html = self::render('languages', ['layout' => 'horizontal']);

        self::assertStringContainsString('<nav class="bootcraft-menu bootcraft-languages bootcraft-menu-horiz', $html);
        self::assertStringContainsString('aria-label="The &amp; &lt;i&gt;languages&lt;/i&gt;"', $html);
        self::assertStringContainsString(
            '<li class="bootcraft-menu-entry bootcraft-menu-active"><a class="bootcraft-menu-link"'
            . ' href="/en/a?b=1&amp;c=2" lang="en-GB" hreflang="en-GB" aria-current="true">English &amp; &lt;b&gt;</a>',
            $html
        );
        self::assertStringContainsString('href="/da/" lang="da-DK" hreflang="da-DK">Dansk</a>', $html);
        self::assertStringContainsString('lang="ar-AA" dir="rtl" hreflang="ar-AA">العربية</a>', $html);
        self::assertStringNotContainsString('javascript', $html);
        self::assertStringNotContainsString('<button', $html);
    }

    public function testAButtonWithTheCurrentLanguageOpensTheOthers(): void
    {
        $html = self::render('languages', ['short' => true]);

        self::assertStringContainsString(
            'aria-expanded="false" aria-controls="bootcraft-e1-languages"><span lang="en-GB">EN'
            . '<span class="visually-hidden"> English &amp; &lt;b&gt;</span></span><span class="bootcraft-menu-arrow"',
            $html
        );
        self::assertStringContainsString('<ul class="bootcraft-menu-list" id="bootcraft-e1-languages"><li', $html);
        self::assertSame(3, substr_count($html, 'hreflang'));
    }

    public function testGuestsLogIn(): void
    {
        $html = self::render('login');

        self::assertStringContainsString('<div class="bootcraft-login-guest bootcraft-menu bootcraft-menu-alw', $html);
        self::assertStringContainsString('aria-controls="bootcraft-e1-panel"', $html);
        // Exactly as Joomla looks for it in pages from its cache.
        self::assertStringContainsString(
            'method="post" aria-label="The &amp; &lt;i&gt;login&lt;/i&gt;">'
            . '<input type="hidden" name="' . str_repeat('0a', 16) . '" value="1">',
            $html
        );
        self::assertMatchesRegularExpression(
            '~<label class="form-label" for="bootcraft-e1-password">[^/]+/i&gt;</label><input class="form-control"'
            . ' name="pass" id="bootcraft-e1-password" type="password" autocomplete="current-password" required>~',
            $html
        );
        self::assertStringContainsString('name="stay" id="bootcraft-e1-remember" type="checkbox" value="yes"', $html);
        self::assertSame(3, substr_count($html, '<a href="/users/'));
        self::assertStringNotContainsString('action="/out"', $html);
    }

    public function testTheFieldsCanStandOnThePageItself(): void
    {
        $html = self::render('login', ['layout' => 'form', 'links' => false]);

        self::assertStringContainsString('action="/in"', $html);
        self::assertStringNotContainsString('bootcraft-menu', $html);
        self::assertStringNotContainsString('<a ', $html);
    }

    public function testThereCanBeOnlyALink(): void
    {
        $html = self::render('login', ['layout' => 'link', 'showButtonText' => false]);

        self::assertStringContainsString('<a class="bootcraft-login-link" href="/users/loginPage?a=1&amp;b=2">', $html);
        self::assertStringContainsString('<span class="visually-hidden">The &amp; &lt;i&gt;login', $html);
        self::assertStringNotContainsString('<form', $html);
    }

    /**
     * @dataProvider layouts
     */
    public function testUsersCanLogOut(string $layout): void
    {
        $html = self::render('login', ['layout' => $layout], new SampleTools('Ann & <b>'));

        self::assertStringContainsString('<form class="bootcraft-login-user" action="/out" method="post">', $html);
        self::assertStringContainsString('<span>Ann &amp; &lt;b&gt;</span>', $html);
        self::assertStringContainsString(' type="submit">The &amp; &lt;i&gt;logout', $html);
        self::assertStringNotContainsString('action="/in"', $html);
        self::assertStringNotContainsString('<a ', $html);
        self::assertStringNotContainsString(
            'Ann',
            self::render('login', ['layout' => $layout, 'showName' => false], new SampleTools('Ann'))
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function layouts(): array
    {
        return ['button' => ['button'], 'form' => ['form'], 'link' => ['link']];
    }

    public function testWhatTheWebsiteDoesNotHaveIsLeftOut(): void
    {
        $tools = new SampleTools('', ['search', 'languages', 'remember', 'register']);

        self::assertSame(self::around(''), self::render('search', [], $tools));
        self::assertSame(self::around(''), self::render('languages', [], $tools));
        $html = self::render('login', [], $tools);
        self::assertStringNotContainsString('checkbox', $html);
        self::assertSame(2, substr_count($html, '<li>'));
    }

    public function testWithoutAWebsiteNothingIsShown(): void
    {
        $renderer = new PageRenderer(Registry::builtIn());

        self::assertSame(self::around(''), $renderer->render(self::page('search', [])));
        self::assertSame(self::around(''), $renderer->render(self::page('languages', [])));
        self::assertStringNotContainsString('<form', $renderer->render(self::page('login', [])));
    }

    public function testItKeepsThemForOtherElements(): void
    {
        $renderer = (new PageRenderer(Registry::builtIn(), tools: new SampleTools()))->with(Registry::builtIn());

        self::assertStringContainsString('action="/in"', $renderer->render(self::page('login', [])));
    }

    /**
     * @dataProvider wrongTemplates
     *
     * @param array<string, mixed> $node
     */
    public function testWrongTemplatesAreRefused(string $type, array $node, string $message): void
    {
        $file = dirname(__DIR__, 2) . '/packages/elements/definitions/search.json';
        $data = json_decode((string) file_get_contents($file), true);

        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage($message);
        Definition::fromArray(['type' => $type, 'template' => ['tag' => 'div', 'content' => [$node]]] + $data);
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function wrongTemplates(): array
    {
        $own   = 'search';
        $other = 'vendor/search';
        $input = ['tag' => 'input', 'attributes' => ['type' => 'text']];

        return [
            'a form of an add-on'           => [$other, ['tag' => 'form', 'form' => 'login'], 'unknown keys: form'],
            'the tag alone of an add-on'    => [$other, ['tag' => 'form'], 'tag must be one of'],
            'a field of an add-on'          => [$other, ['input' => 'password'] + $input, 'unknown keys: input'],
            'a word for an add-on'          => [$other, ['siteText' => 'login'], 'must have one of'],
            'a name for an add-on'          => [$other, ['userName' => true], 'must have one of'],
            'languages for an add-on'       => [$other, ['languageList' => 'list', 'short' => 'x'], 'must have one of'],
            'a password for an add-on'      => [
                $other, ['tag' => 'input', 'attributes' => ['type' => 'password']], 'input needs the attribute',
            ],
            'a password without its field'  => [
                $own, ['tag' => 'input', 'input' => 'query', 'attributes' => ['type' => 'password']], 'input needs',
            ],
            'autocomplete for an add-on'    => [
                $other, ['tag' => 'input', 'attributes' => ['type' => 'text', 'autocomplete' => 'username']], '"off"',
            ],
            'an unknown form'               => [$own, ['tag' => 'form', 'form' => 'delete'], '/form is not possible'],
            'a form without a name'         => [$own, ['tag' => 'form'], 'needs "form"'],
            'a form on another tag'         => [$own, ['tag' => 'div', 'form' => 'login'], '/form is not possible'],
            'an unknown field'              => [$own, ['input' => 'token'] + $input, '/input is not possible'],
            'an unknown page'               => [$own, ['tag' => 'a', 'page' => 'admin'], '/page is not possible'],
            'an unknown need'               => [$own, ['tag' => 'div', 'needs' => 'x'], '/needs is not possible'],
            'a page and a home'             => [$own, ['tag' => 'a', 'page' => 'reset', 'home' => true], '"home"'],
            'an unknown word'               => [$own, ['siteText' => 'x'], 'siteText must be one of'],
            'a word for what is not a text' => [$own, ['siteText' => 'login', 'text' => 'color'], 'type that cannot'],
            'submit that is false'          => [$own, ['tag' => 'button', 'submit' => false], '/submit is not'],
        ];
    }

    /**
     * @param array<string, mixed> $props
     */
    private static function render(string $type, array $props = [], ?SampleTools $tools = null): string
    {
        $renderer = new PageRenderer(Registry::builtIn(), tools: $tools ?? new SampleTools());

        return $renderer->render(self::page($type, $props));
    }

    /**
     * @param array<string, mixed> $props
     */
    private static function page(string $type, array $props): Page
    {
        $element = ['id' => 'e1', 'type' => $type, 'version' => 1, 'props' => (object) $props, 'children' => []];

        return (new PageReader(Registry::builtIn()))->read((string) json_encode(['schemaVersion' => 2, 'root' => [[
            'id' => 's1', 'type' => 'section', 'version' => 1, 'props' => (object) [], 'children' => [$element],
        ]]]));
    }

    private static function around(string $html): string
    {
        return "<section><div class=\"container\">$html</div></section>";
    }
}
