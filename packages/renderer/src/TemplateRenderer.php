<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

use Sitefactory\Bootcraft\Elements\Breakpoint;
use Sitefactory\Bootcraft\Elements\Condition;
use Sitefactory\Bootcraft\Elements\Definition;
use Sitefactory\Bootcraft\Elements\Icons;
use Sitefactory\Bootcraft\Elements\MediaUrl;
use Sitefactory\Bootcraft\Elements\RichText;
use Sitefactory\Bootcraft\Elements\SafeUrl;
use Sitefactory\Bootcraft\Elements\Setting\ColorType;
use Sitefactory\Bootcraft\Elements\Setting\EmbedType;
use Sitefactory\Bootcraft\Elements\Setting\ImageType;
use Sitefactory\Bootcraft\Elements\Setting\ListType;
use Sitefactory\Bootcraft\Elements\Setting\RichTextType;
use Sitefactory\Bootcraft\Elements\TemplateChecker;

/**
 * Fills in the template of an element. The definition has checked the template already.
 *
 * Every text, attribute and address is escaped here, whatever the page reader has checked before. Raw HTML is not.
 */
final class TemplateRenderer
{
    public function __construct(
        private readonly LinkResolver $links,
        private readonly MediaResolver $media = new PlainMedia(),
        private readonly FieldValues $fields = new NoFields(),
        private readonly Navigation $navigation = new NoNavigation(),
        private readonly VisitorTools $tools = new NoVisitorTools()
    ) {
    }

    /**
     * @param array<string, mixed> $props    All settings of the element.
     * @param string               $children The rendered children.
     * @param string               $id       The id of the element.
     * @param StyleClasses|null    $styles   Null if the element has no styles.
     * @param string               $labels   The rendered labels of the children.
     */
    public function render(
        Definition $definition,
        array $props,
        string $children,
        string $id,
        ?StyleClasses $styles = null,
        Place $place = new Place(),
        string $labels = ''
    ): string {
        $scope = new Scope($definition->settings, $props, $id, styles: $styles, place: $place);

        return $this->node($definition->template, $scope, ['children' => $children, 'labels' => $labels], true);
    }

    /**
     * What the element around this one shows of it in another place, or an empty text if there is nothing.
     *
     * @param array<string, mixed> $props All settings of the element.
     */
    public function label(Definition $definition, array $props, string $id, Place $place): string
    {
        return $definition->label === null
            ? ''
            : $this->node($definition->label, new Scope($definition->settings, $props, $id, place: $place), []);
    }

    /**
     * @param array<string, mixed>  $node
     * @param array<string, string> $slots
     */
    private function node(array $node, Scope $scope, array $slots, bool $isOutermost = false): string
    {
        if (isset($node['if']) && !self::applies($node['if'], $scope)) {
            return '';
        }

        if (isset($node['needs']) && !$this->isThere($node['needs'])) {
            return '';
        }

        if (isset($node['siteText'])) {
            return self::escape($this->siteText($node['siteText'], $node['text'] ?? null, $scope));
        }

        if (isset($node['text'])) {
            $value = (string) $scope->props[$node['text']];

            return self::escape($scope->settings[$node['text']]->type instanceof EmbedType
                ? EmbedType::provider($value)
                : $value);
        }

        if (isset($node['richText'])) {
            return RichText::clean($scope->props[$node['richText']], $this->links->resolve(...));
        }

        if (isset($node['icon'])) {
            return self::icon($scope->props[$node['icon']]);
        }

        if (isset($node['html'])) {
            // The only place where something is not escaped. Whoever wrote it has the permission for it.
            return $scope->props[$node['html']];
        }

        if (isset($node['menuList'])) {
            return MenuRenderer::render(
                $this->menu($node['menuList'], $scope),
                $scope->id('menu'),
                $scope->props[$node['submenus']]
            );
        }

        if (isset($node['languageList'])) {
            return LanguageRenderer::render(
                $this->tools->languages(),
                $scope->id('languages'),
                $scope->props[$node['short']],
                $node['languageList'] === 'button',
                $this->tools->text('languages')
            );
        }

        if (isset($node['userName'])) {
            return self::escape($this->tools->user());
        }

        if (isset($node['slot'])) {
            return $slots[$node['slot']];
        }

        if (isset($node['each'])) {
            return $this->each($node, $scope, $slots);
        }

        $tag = $node['tag'];

        if (is_array($tag)) {
            $tag = self::mapped($tag['map'], $scope->props[$tag['setting']]);
        }

        // Without its file, nobody would see more than a broken image.
        if (isset($node['source']) && $this->address($scope, $node['source']) === '') {
            return '';
        }

        // Nobody needs a button that opens nothing.
        if (isset($node['menu']) && $this->menu($node['menu'], $scope) === []) {
            return '';
        }

        // A form that this visitor cannot use, or a page that the website does not have.
        if (isset($node['form']) || isset($node['page'])) {
            if (!$this->isThere($node['form'] ?? $node['page'])) {
                return '';
            }
        }

        $field = isset($node['field']) ? $this->field($node, $scope) : null;

        // Without a value, its tag would be an empty box.
        if ($field === '') {
            return '';
        }

        $html = "<$tag" . $this->attributes($node, $scope, $isOutermost) . '>';

        if (in_array($tag, TemplateChecker::VOID_TAGS, true)) {
            return $html;
        }

        if (isset($node['form'])) {
            $html .= $this->hidden($node['form']);
        }

        return $html . ($field ?? $this->content($node['content'] ?? [], $scope, $slots)) . "</$tag>";
    }

    /**
     * Whether the website offers something to this visitor: a form, one of its fields, a page, or other languages.
     */
    private function isThere(string $name): bool
    {
        if ($name === 'languages') {
            return $this->tools->languages() !== [];
        }

        if (in_array($name, TemplateChecker::PAGES, true)) {
            return SafeUrl::isSafe($this->tools->page($name)) && $this->tools->page($name) !== '';
        }

        if (isset(TemplateChecker::FORMS[$name])) {
            return $this->tools->form($name) !== null;
        }

        return $this->fieldName($name) !== '';
    }

    /**
     * What the CMS calls a field of a form. Empty if it has none.
     */
    private function fieldName(string $name): string
    {
        foreach (TemplateChecker::FORMS as $form => $fields) {
            if (in_array($name, $fields, true)) {
                return $this->tools->form($form)?->fields[$name] ?? '';
            }
        }

        return '';
    }

    /**
     * Joomla finds the form token in pages from its cache only if it is written exactly like this.
     */
    private function hidden(string $form): string
    {
        $html = '';

        foreach ($this->tools->form($form)?->hidden ?? [] as $name => $value) {
            $html .= '<input type="hidden" name="' . self::escape((string) $name) . '" value="' . self::escape($value)
                . '">';
        }

        return $html;
    }

    /**
     * The text of a setting, or if it is empty, the word of the CMS for it.
     */
    private function siteText(string $name, ?string $setting, Scope $scope): string
    {
        $own = $setting === null ? '' : (string) $scope->props[$setting];

        return trim($own) === '' ? $this->tools->text($name) : $own;
    }

    /**
     * @param string $name The name of the setting.
     *
     * @return list<MenuEntry>
     */
    private function menu(string $name, Scope $scope): array
    {
        return $scope->props[$name] === '' ? [] : $this->navigation->menu($scope->props[$name]);
    }

    /**
     * @param array<string, mixed> $node
     */
    private function field(array $node, Scope $scope): string
    {
        $name = $scope->props[$node['field']];

        return $name === '' ? '' : trim($this->fields->field($name, $scope->props[$node['fieldLabel']]));
    }

    /**
     * @param list<array<string, mixed>> $content
     * @param array<string, string>      $slots
     */
    private function content(array $content, Scope $scope, array $slots): string
    {
        $html = '';

        foreach ($content as $child) {
            $html .= $this->node($child, $scope, $slots);
        }

        return $html;
    }

    /**
     * @param array<string, mixed>  $node
     * @param array<string, string> $slots
     */
    private function each(array $node, Scope $scope, array $slots): string
    {
        $list = $scope->settings[$node['each']]->type;
        assert($list instanceof ListType);
        $html = '';

        foreach (array_values($scope->props[$node['each']]) as $i => $item) {
            $html .= $this->content($node['content'], $scope->inside($list->settings, $item, $i), $slots);
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function attributes(array $node, Scope $scope, bool $isOutermost): string
    {
        $classes = [];

        foreach ($node['classes'] ?? [] as $entry) {
            array_push($classes, ...$this->classes($entry, $scope));
        }

        array_push($classes, ...$scope->styles?->for(isset($node['styles']), $isOutermost) ?? []);

        $attributes = ['class' => implode(' ', array_unique($classes))];

        if ($node['tag'] === 'button') {
            // Otherwise, it would send a form that happens to be around it.
            $attributes['type'] = isset($node['submit']) ? 'submit' : 'button';
        }

        if (isset($node['form'])) {
            $form       = $this->tools->form($node['form']);
            $attributes += ['action' => $form?->action ?? '', 'method' => $form?->isPost ? 'post' : 'get'];
        }

        if (isset($node['input'])) {
            $attributes['name'] = $this->fieldName($node['input']);
        }

        foreach ($node['attributes'] ?? [] as $name => $value) {
            $attributes[$name] = $this->attribute($name, $value, $scope);
        }

        $attributes['style'] = $this->variables($node['variables'] ?? [], $scope);

        if (isset($node['link'])) {
            $attributes += $this->link($scope, $node['link']);
        }

        if (isset($node['home'])) {
            $home               = $this->navigation->home();
            $attributes['href'] = SafeUrl::isSafe($home) ? $home : '';
        }

        if (isset($node['page'])) {
            $attributes['href'] = $this->tools->page($node['page']);
        }

        if (isset($node['source'])) {
            $attributes += $this->source($node, $scope);
        }

        $html = '';

        foreach ($attributes as $name => $value) {
            $html .= match (true) {
                $value === true                    => " $name",
                // An empty "alt" says that the image can be ignored. Without it, screen readers read the address.
                $value === '' && $name === 'alt'   => ' alt=""',
                $value === '' || $value === false  => '',
                default                            => " $name=\"" . self::escape($value) . '"',
            };
        }

        return $html;
    }

    private function attribute(string $name, mixed $value, Scope $scope): string|bool
    {
        if (!is_array($value)) {
            return $value;
        }

        if (isset($value['id'])) {
            return isset($value['if']) && !self::applies($value['if'], $scope) ? '' : $scope->id($value['id']);
        }

        if (isset($value['siteText'])) {
            return $this->siteText($value['siteText'], $value['setting'] ?? null, $scope);
        }

        if (isset($value['target'])) {
            return '#' . (isset($value['of'])
                ? Scope::idOf((string) $scope->place->parent, $value['target'])
                : $scope->id($value['target']));
        }

        if (isset($value['place'])) {
            return (string) $scope->place->position;
        }

        if (isset($value['current'])) {
            return $value['current'][$scope->place->isCurrent() ? 'true' : 'false'];
        }

        $setting = $scope->props[$value['setting']];

        if (isset(TemplateChecker::BOOLEAN_ATTRIBUTES[$name])) {
            return $setting === true;
        }

        if ($name === 'id') {
            return preg_match('/' . TemplateChecker::ID_VALUE . '/D', $setting) ? $setting : '';
        }

        if (isset($value['map'])) {
            return self::mapped($value['map'], $setting);
        }

        return $scope->settings[$value['setting']]->type instanceof ColorType
            ? ColorType::css($setting)
            : (string) $setting;
    }

    /**
     * Settings as CSS variables. A responsive one gives a variable for every screen size, so that a style sheet can
     * use "--columns-lg" without knowing whether somebody has set a value for exactly this size.
     *
     * @param array<string, array<string, string>> $variables
     */
    private function variables(array $variables, Scope $scope): string
    {
        $css = '';

        foreach ($variables as $name => $entry) {
            $value  = $scope->props[$entry['setting']];
            $values = [Breakpoint::BASE => $value];

            if ($scope->settings[$entry['setting']]->responsive) {
                $last = null;

                foreach (Breakpoint::ALL as $breakpoint) {
                    $values[$breakpoint] = $last = $value[$breakpoint] ?? $last;
                }
            }

            foreach ($values as $breakpoint => $single) {
                // Whatever came past the checks must not be able to end this value and start something else.
                if (preg_match('/^(#|global:)?[A-Za-z0-9_-]+$/D', (string) $single)) {
                    $css .= $name . ($breakpoint === Breakpoint::BASE ? '' : "-$breakpoint")
                        . ':' . ColorType::css((string) $single) . ($entry['unit'] ?? '') . ';';
                }
            }
        }

        return $css;
    }

    /**
     * The address of an image or another file for visitors, or an empty text if there is none.
     *
     * @param string $name The name of its setting.
     */
    private function address(Scope $scope, string $name): string
    {
        $file    = $scope->props[$name];
        $isValid = $scope->settings[$name]->type->problems($file) === [] && $file['src'] !== '';
        $address = $isValid ? $this->media->resolveMedia($file['src']) : '';

        return MediaUrl::isSafe($address) ? $address : '';
    }

    /**
     * @param array<string, mixed> $node
     *
     * @return array<string, string>
     */
    private function source(array $node, Scope $scope): array
    {
        $file       = $scope->props[$node['source']];
        $attributes = ['src' => $this->address($scope, $node['source'])];

        if (($file['width'] ?? 0) > 0 && $file['height'] > 0) {
            $attributes += ['width' => (string) $file['width'], 'height' => (string) $file['height']];
        }

        return $attributes + (isset($node['poster'])
            ? ['poster' => $this->address($scope, $node['poster'])]
            : []);
    }

    /**
     * A link setting, the file of an image, or the page of a video on the website of its provider.
     *
     * @return array<string, string>
     */
    private function link(Scope $scope, string $name): array
    {
        [$type, $link] = [$scope->settings[$name]->type, $scope->props[$name]];

        if ($type instanceof ImageType) {
            return ['href' => $this->address($scope, $name)];
        }

        if ($type instanceof EmbedType) {
            return ['href' => EmbedType::page($link), 'target' => '_blank', 'rel' => 'noopener'];
        }

        $url = $link['url'] !== '' && SafeUrl::isSafe($link['url']) ? $this->links->resolve($link['url']) : '';

        if ($url === '' || !SafeUrl::isSafe($url)) {
            return [];
        }

        return ['href' => $url] + ($link['newTab'] ? ['target' => '_blank', 'rel' => 'noopener'] : []);
    }

    /**
     * @param string|array<string, mixed> $entry
     *
     * @return string[]
     */
    private function classes(string|array $entry, Scope $scope): array
    {
        if (is_string($entry)) {
            return [$entry];
        }

        if (isset($entry['if']) && !self::applies($entry['if'], $scope)) {
            return [];
        }

        if (!isset($entry['setting'])) {
            return [$entry['class']];
        }

        $value   = $scope->props[$entry['setting']];
        $values  = $scope->settings[$entry['setting']]->responsive ? $value : [Breakpoint::BASE => $value];
        $classes = [];

        foreach ($values as $breakpoint => $single) {
            $isBase = $breakpoint === Breakpoint::BASE;

            if ($isBase && array_key_exists('omitBase', $entry) && $entry['omitBase'] === $single) {
                continue;
            }

            $pattern   = $entry['class'] ?? self::mapped($entry['map'], $single);
            $classes[] = strtr($pattern, [
                '{infix}' => $isBase ? '' : "-$breakpoint",
                '{value}' => is_bool($single) ? '' : (string) $single,
            ]);
        }

        return array_values(array_filter($classes, static fn (string $class): bool => $class !== ''));
    }

    /**
     * @param array<mixed> $condition One condition or a list of them.
     */
    private static function applies(array $condition, Scope $scope): bool
    {
        foreach (Condition::all($condition) as $single) {
            if (!self::singleApplies($single, $scope)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $condition
     */
    private static function singleApplies(array $condition, Scope $scope): bool
    {
        if (isset($condition['any'])) {
            foreach ($condition['any'] as $single) {
                if (self::applies($single, $scope)) {
                    return true;
                }
            }

            return false;
        }

        if (isset($condition['position'])) {
            return ($scope->position === 0) === ($condition['position'] === 'first');
        }

        if (isset($condition['current'])) {
            return $scope->place->isCurrent() === $condition['current'];
        }

        $value = $scope->props[$condition['setting']];

        if (array_key_exists('is', $condition) && $value !== $condition['is']) {
            return false;
        }

        if (array_key_exists('isNot', $condition)) {
            return $value !== $condition['isNot'];
        }

        if (array_key_exists('is', $condition)) {
            return true;
        }

        $type = $scope->settings[$condition['setting']]->type;

        // Without a comparison, the question is whether the setting holds anything.
        $holdsSomething = match (true) {
            is_bool($value)               => $value,
            $type instanceof ListType     => $value !== [],
            is_array($value)              => ($value['url'] ?? $value['src']) !== '',
            $type instanceof RichTextType => !RichText::isEmpty($value),
            default                       => trim($value) !== '',
        };

        return $holdsSomething !== isset($condition['empty']);
    }

    /**
     * An icon in the colour and size of the text around it. Screen readers skip it, so the element needs a text for
     * what the icon says.
     */
    private static function icon(string $name): string
    {
        $paths = '';

        foreach (Icons::all()[$name]['paths'] ?? [] as $path) {
            $paths .= '<path d="' . self::escape($path['d']) . '"'
                . (isset($path['evenodd']) ? ' fill-rule="evenodd"' : '') . '></path>';
        }

        return $paths === '' ? '' : '<svg class="bootcraft-icon" width="1em" height="1em" viewBox="0 0 '
            . Icons::SIZE . ' ' . Icons::SIZE . "\" fill=\"currentColor\" aria-hidden=\"true\">$paths</svg>";
    }

    /**
     * @param array<int|string, string> $map
     */
    private static function mapped(array $map, mixed $value): string
    {
        $key = is_bool($value) ? ($value ? 'true' : 'false') : $value;

        return $map[$key] ?? $map['*'];
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
