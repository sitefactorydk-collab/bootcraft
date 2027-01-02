<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements;

use JsonException;
use Sitefactory\Bootcraft\Elements\Setting\FieldType;
use Sitefactory\Bootcraft\Elements\Setting\HtmlType;
use Sitefactory\Bootcraft\Elements\Setting\MenuType;
use Sitefactory\Bootcraft\Elements\Setting\Setting;

/**
 * Everything there is to know about one element. It is pure data, normally read from a JSON file, and the only
 * description of the element that the editor, the renderer and the JSON Schema use.
 */
final class Definition
{
    /**
     * Elements in this group can be placed wherever the group is allowed.
     */
    public const GROUP_CONTENT = 'content';

    /**
     * Sections, rows and columns. Other elements must name them to allow them.
     */
    public const GROUP_LAYOUT = 'layout';

    /** The scripts of Bootstrap 5.3 that an element can ask for. */
    public const BOOTSTRAP = [
        'alert', 'button', 'carousel', 'collapse', 'dropdown', 'modal', 'offcanvas', 'popover', 'scrollspy', 'tab',
        'toast',
    ];

    private const NAME = '[a-z][a-z0-9]*(?:-[a-z0-9]+)*';

    /**
     * "heading" for our own elements, "vendor/faq" for elements from others.
     */
    public const TYPE = '~^(?=.{1,80}$)(?:' . self::NAME . '/)?' . self::NAME . '$~D';

    /**
     * @param string[]                $children   Types it may contain, and "@group" for a whole group.
     * @param array<string, string>   $groups     Name => title of the groups in the settings panel, in order.
     * @param array<string, Setting>  $settings
     * @param array<string, mixed>    $template
     * @param string[]                $styles     Names of CSS files that the element needs.
     * @param string[]                $scripts    Names of JavaScript files that the element needs.
     * @param string[]                $bootstrap  Names of the scripts of Bootstrap that it needs, such as "collapse".
     * @param string[]                $looks      Names of the styles that it can have.
     * @param array<int, Migration>   $migrations
     * @param array<string, mixed>|null $label    What the element around it shows of this one in another place, such as
     *                                            the tab of a panel.
     */
    private function __construct(
        public readonly string $type,
        public readonly int $version,
        public readonly string $title,
        public readonly string $description,
        public readonly string $group,
        public readonly array $children,
        public readonly array $groups,
        public readonly array $settings,
        public readonly array $template,
        public readonly array $styles,
        public readonly array $scripts,
        public readonly array $bootstrap,
        public readonly array $looks,
        private readonly array $migrations,
        public readonly ?array $label
    ) {
    }

    public static function fromFile(string $file): self
    {
        $json = is_file($file) ? file_get_contents($file) : false;

        if ($json === false) {
            throw new InvalidDefinition("$file cannot be read");
        }

        try {
            return self::fromArray(json_decode($json, true, 64, JSON_THROW_ON_ERROR));
        } catch (JsonException | InvalidDefinition $e) {
            throw new InvalidDefinition(basename($file) . ': ' . $e->getMessage(), 0, $e);
        }
    }

    public static function fromArray(mixed $data): self
    {
        $data = Shape::object(
            $data,
            'the definition',
            ['type', 'version', 'title', 'description', 'group', 'children', 'settings', 'template'],
            ['groups', 'assets', 'migrations', 'styles', 'label']
        );

        Shape::matching($data['type'], self::TYPE, 'type');

        if (!is_int($data['version']) || $data['version'] < 1) {
            throw new InvalidDefinition('version must be a whole number from 1');
        }

        if (!in_array($data['group'], [self::GROUP_CONTENT, self::GROUP_LAYOUT], true)) {
            throw new InvalidDefinition('group must be content or layout');
        }

        foreach (Shape::list($data['children'], 'children') as $child) {
            if ($child !== '@' . self::GROUP_CONTENT) {
                Shape::matching($child, self::TYPE, 'every entry in children');
            }
        }

        $groups   = self::groups($data['groups'] ?? []);
        $settings = Setting::allFromArray($data['settings'], 'settings', array_keys($groups));

        // Add-ons have PHP for what a template cannot do, and elements that are made on the website must not have it.
        if (str_contains($data['type'], '/') && self::hasHtml($settings)) {
            throw new InvalidDefinition('only elements of the page builder itself can have raw HTML');
        }

        if (str_contains($data['type'], '/') && self::has(FieldType::class, $settings)) {
            throw new InvalidDefinition('only elements of the page builder itself can have custom fields');
        }

        if (str_contains($data['type'], '/') && self::has(MenuType::class, $settings)) {
            throw new InvalidDefinition('only elements of the page builder itself can have menus');
        }

        $used     = array_map(static fn (Setting $setting): ?string => $setting->group, $settings);

        if (array_diff(array_keys($groups), $used) !== []) {
            throw new InvalidDefinition('groups has a group without settings');
        }

        $assets = Shape::object($data['assets'] ?? [], 'assets', [], ['styles', 'scripts', 'bootstrap']);

        TemplateChecker::check(
            $data['template'],
            $settings,
            $data['children'] !== [],
            $data['label'] ?? null,
            !str_contains($data['type'], '/')
        );

        return new self(
            $data['type'],
            $data['version'],
            Shape::text($data['title'], 'title'),
            Shape::text($data['description'], 'description'),
            $data['group'],
            $data['children'],
            $groups,
            $settings,
            $data['template'],
            self::files($assets['styles'] ?? [], 'css', 'assets/styles'),
            self::files($assets['scripts'] ?? [], 'js', 'assets/scripts'),
            self::bootstrap($assets['bootstrap'] ?? []),
            isset($data['styles'])
                ? Styles::builtIn()->named($data['styles'], 'styles')
                : array_keys(Styles::builtIn()->all),
            Migration::listFromArray($data['migrations'] ?? [], $data['version']),
            $data['label'] ?? null
        );
    }

    /**
     * @return array<string, string>
     */
    private static function groups(mixed $data): array
    {
        if (!Shape::isObject($data)) {
            throw new InvalidDefinition('groups must be an object');
        }

        foreach ($data as $name => $group) {
            Shape::matching((string) $name, Setting::NAME, "groups: the name $name");
            Shape::text(Shape::object($group, "groups/$name", ['title'])['title'], "groups/$name/title");
        }

        return array_map(static fn (array $group): string => $group['title'], $data);
    }

    /**
     * Only names, no paths: where the files are is a matter of the CMS.
     *
     * @return string[]
     */
    private static function files(mixed $names, string $extension, string $where): array
    {
        foreach (Shape::list($names, $where) as $name) {
            Shape::matching($name, "/^[a-z0-9]+(?:[._-][a-z0-9]+)*\\.$extension\$/D", "$where: every file name");
        }

        return $names;
    }

    /**
     * Where the scripts of Bootstrap come from is a matter of the CMS: Joomla has its own.
     *
     * @return string[]
     */
    private static function bootstrap(mixed $names): array
    {
        foreach (Shape::list($names, 'assets/bootstrap') as $name) {
            if (!in_array($name, self::BOOTSTRAP, true)) {
                throw new InvalidDefinition('every entry in assets/bootstrap must be one of: '
                    . implode(', ', self::BOOTSTRAP));
            }
        }

        return $names;
    }

    /**
     * Whether it can hold raw HTML. Then a user needs a permission to add or change it.
     */
    public function isRaw(): bool
    {
        return self::hasHtml($this->settings);
    }

    /**
     * @param array<string, Setting> $settings
     */
    private static function hasHtml(array $settings): bool
    {
        return self::has(HtmlType::class, $settings);
    }

    /**
     * @param class-string           $type
     * @param array<string, Setting> $settings
     */
    private static function has(string $type, array $settings): bool
    {
        return array_filter($settings, static fn (Setting $setting): bool => $setting->type instanceof $type) !== [];
    }

    public function accepts(self $child): bool
    {
        return in_array($child->type, $this->children, true) || in_array('@' . $child->group, $this->children, true);
    }

    /**
     * @param array<string, mixed> $props Settings as saved by an earlier version.
     *
     * @return array<string, mixed>
     */
    public function migrate(array $props, int $fromVersion): array
    {
        for ($version = $fromVersion; $version < $this->version; $version++) {
            $props = $this->migrations[$version]->apply($props);
        }

        return $props;
    }
}
