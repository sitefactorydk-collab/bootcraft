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
use Sitefactory\Bootcraft\Elements\InvalidPage;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\PageReader;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Renderer\FieldValues;
use Sitefactory\Bootcraft\Renderer\PageRenderer;

/**
 * The element that shows a custom field of the CMS.
 */
final class CustomFieldTest extends TestCase
{
    public function testItShowsWhatTheCmsGives(): void
    {
        self::assertSame(
            self::around('<div class="bootcraft-custom-field">Price: <b>5</b></div>'),
            self::render(['field' => 'price'])
        );
        self::assertSame(
            self::around('<div class="bootcraft-custom-field"><b>5</b></div>'),
            self::render(['field' => 'price', 'showLabel' => false])
        );
    }

    /**
     * @dataProvider withoutValue
     */
    public function testWithoutAValueNothingIsLeft(string $name): void
    {
        $styles = ['backgroundColor' => ['base' => '#0b6b61']];

        self::assertSame(self::around(''), self::render(['field' => $name], $styles));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function withoutValue(): array
    {
        return ['not chosen' => [''], 'without a value' => ['empty'], 'deleted' => ['deleted']];
    }

    public function testAPageWithoutFieldsShowsNothing(): void
    {
        $renderer = new PageRenderer(Registry::builtIn());

        self::assertSame(self::around(''), $renderer->render(self::page(['field' => 'price'])));
    }

    public function testItKeepsItsFieldsForOtherElements(): void
    {
        $html = self::renderer()->with(Registry::builtIn())->render(self::page(['field' => 'price']));

        self::assertStringContainsString('<b>5</b>', $html);
    }

    /**
     * @dataProvider names
     */
    public function testOnlyNamesAreAccepted(mixed $name, bool $isValid): void
    {
        if (!$isValid) {
            $this->expectException(InvalidPage::class);
        }

        self::assertSame($name, self::page(['field' => $name])->root[0]->children[0]->props['field']);
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function names(): array
    {
        return [
            'a name'           => ['opening-hours', true],
            'another language' => ['åbningstider_2', true],
            'a tag'            => ['<b>', false],
            'a code'           => ['price} {loadmodule login', false],
            'a line break'     => ["price\n", false],
            'a number'         => [5, false],
            'too long'         => [str_repeat('a', 256), false],
        ];
    }

    public function testOnlyOurOwnElementsCanHaveOne(): void
    {
        $data = json_decode((string) file_get_contents(
            dirname(__DIR__, 2) . '/packages/elements/definitions/field.json'
        ), true);
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessage('custom fields');

        Definition::fromArray(['type' => 'vendor/field'] + $data);
    }

    /**
     * @dataProvider wrongTemplates
     *
     * @param array<string, mixed> $template
     */
    public function testItNeedsATagOfItsOwn(array $template): void
    {
        $data = json_decode((string) file_get_contents(
            dirname(__DIR__, 2) . '/packages/elements/definitions/field.json'
        ), true);
        $this->expectException(InvalidDefinition::class);

        Definition::fromArray(['template' => $template] + $data);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function wrongTemplates(): array
    {
        $field = ['field' => 'field', 'fieldLabel' => 'showLabel'];

        return [
            'inside a paragraph' => [['tag' => 'p'] + $field],
            'with other content' => [['tag' => 'div', 'content' => [['tag' => 'hr']]] + $field],
            'not a field'        => [['tag' => 'div', 'field' => 'showLabel'] + $field],
            'without the label'  => [['tag' => 'div', 'field' => 'field']],
            'inside a button'    => [['tag' => 'button', 'content' => [['tag' => 'div'] + $field]]],
        ];
    }

    private static function renderer(): PageRenderer
    {
        return new PageRenderer(Registry::builtIn(), fields: new class () implements FieldValues {
            public function field(string $name, bool $withLabel): string
            {
                return match ($name) {
                    'price' => ($withLabel ? 'Price: ' : '') . "<b>5</b>\n",
                    default => " \n",
                };
            }
        });
    }

    /**
     * @param array<string, mixed>                $props
     * @param array<string, array<string, mixed>> $styles
     */
    private static function render(array $props, array $styles = []): string
    {
        return self::renderer()->render(self::page($props, $styles));
    }

    /**
     * @param array<string, mixed>                $props
     * @param array<string, array<string, mixed>> $styles
     */
    private static function page(array $props, array $styles = []): Page
    {
        $field = ['id' => 'f1', 'type' => 'field', 'version' => 1, 'props' => $props, 'children' => []];

        return (new PageReader(Registry::builtIn()))->read((string) json_encode(['schemaVersion' => 2, 'root' => [[
            'id' => 's1', 'type' => 'section', 'version' => 1, 'props' => (object) [],
            'children' => [$field + ($styles === [] ? [] : ['styles' => $styles])],
        ]]]));
    }

    private static function around(string $html): string
    {
        return "<section><div class=\"container\">$html</div></section>";
    }
}
