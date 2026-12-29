<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Elements;

use JsonException;
use Sitefactory\SFPageBuilder\Elements\Setting\Setting;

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

    private const NAME = '[a-z][a-z0-9]*(?:-[a-z0-9]+)*';

    /**
     * "heading" for our own elements, "vendor/faq" for elements from others.
     */
    public const TYPE = '~^(?=.{1,80}$)(?:' . self::NAME . '/)?' . self::NAME . '$~D';

    /**
     * @param string[]                $children   Types it may contain, and "@group" for a whole group.
     * @param array<string, Setting>  $settings
     * @param array<string, mixed>    $template
     * @param array<int, Migration>   $migrations
     */
    private function __construct(
        public readonly string $type,
        public readonly int $version,
        public readonly string $title,
        public readonly string $description,
        public readonly string $group,
        public readonly array $children,
        public readonly array $settings,
        public readonly array $template,
        private readonly array $migrations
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
            ['migrations']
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

        if (!Shape::isObject($data['settings'])) {
            throw new InvalidDefinition('settings must be an object');
        }

        $settings = [];

        foreach ($data['settings'] as $name => $setting) {
            $settings[$name] = Setting::fromArray((string) $name, $setting, "settings/$name");
        }

        TemplateChecker::check($data['template'], $settings, $data['children'] !== []);

        return new self(
            $data['type'],
            $data['version'],
            Shape::text($data['title'], 'title'),
            Shape::text($data['description'], 'description'),
            $data['group'],
            $data['children'],
            $settings,
            $data['template'],
            Migration::listFromArray($data['migrations'] ?? [], $data['version'])
        );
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
