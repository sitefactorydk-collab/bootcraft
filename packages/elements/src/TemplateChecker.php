<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Elements;

use Sitefactory\Bootcraft\Elements\Setting\BooleanType;
use Sitefactory\Bootcraft\Elements\Setting\ChoiceType;
use Sitefactory\Bootcraft\Elements\Setting\ColorType;
use Sitefactory\Bootcraft\Elements\Setting\EmbedType;
use Sitefactory\Bootcraft\Elements\Setting\FieldType;
use Sitefactory\Bootcraft\Elements\Setting\FileType;
use Sitefactory\Bootcraft\Elements\Setting\HtmlType;
use Sitefactory\Bootcraft\Elements\Setting\IconType;
use Sitefactory\Bootcraft\Elements\Setting\ImageType;
use Sitefactory\Bootcraft\Elements\Setting\IntegerType;
use Sitefactory\Bootcraft\Elements\Setting\LinkType;
use Sitefactory\Bootcraft\Elements\Setting\ListType;
use Sitefactory\Bootcraft\Elements\Setting\MenuType;
use Sitefactory\Bootcraft\Elements\Setting\RichTextType;
use Sitefactory\Bootcraft\Elements\Setting\Setting;
use Sitefactory\Bootcraft\Elements\Setting\TextType;

/**
 * Checks the template of an element definition. docs/element-definitions.md describes the language.
 *
 * A template is data: it can choose tags, classes and attributes from fixed lists and place settings, but it
 * cannot run code or output anything unescaped. The only exception is {"html": …}, which needs a setting with raw HTML.
 * Definition gives those only to our own elements.
 */
final class TemplateChecker
{
    /** Tags that may contain blocks such as paragraphs, and so formatted text and other elements. */
    private const CONTAINERS = [
        'div', 'section', 'article', 'aside', 'header', 'footer', 'nav', 'blockquote', 'figure', 'figcaption',
        'li', 'dd', 'details', 'td',
    ];

    /** The tags of tables, and what they must be directly inside of. Browsers throw away what is somewhere else. */
    private const TABLE = [
        'caption' => ['table'],
        'thead'   => ['table'],
        'tbody'   => ['table'],
        'tr'      => ['thead', 'tbody'],
        'th'      => ['tr'],
        'td'      => ['tr'],
    ];

    private const TAGS = [
        ...self::CONTAINERS,
        'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'strong', 'em', 'small', 'cite', 'ul', 'ol', 'dl', 'dt',
        'a', 'button', 'label', 'input', 'summary', 'hr', 'br',
        'img', 'video', 'track',
        'table', 'caption', 'thead', 'tbody', 'tr', 'th',
    ];

    public const VOID_TAGS = ['hr', 'br', 'input', 'img', 'track'];

    /** Tags that show a file. Its address comes from the setting in "source". Without one, the tag is left out. */
    public const SOURCE_TAGS = ['img', 'video', 'track'];

    /** Tags with rules of their own, so a template cannot choose between them and other tags. */
    private const SPECIAL = [
        'a', 'button', 'label', 'details', 'video', 'table', 'caption', 'thead', 'tbody', 'tr', 'th', 'td',
        ...self::VOID_TAGS,
    ];

    /** Tags that people operate. None of them can be inside a link or a button. */
    private const INTERACTIVE = ['a', 'button', 'label', 'input', 'details', 'video'];

    /** The names "data-gjs-" and "data-bootcraft-" belong to the editor. */
    private const ATTRIBUTE = '/^(title|lang|dir|role|tabindex|aria-[a-z]+'
        . '|data-(?!gjs-|bootcraft-)[a-z][a-z0-9]*(-[a-z0-9]+)*)$/D';

    /** Attributes that only some tags have. */
    private const TAG_ATTRIBUTES = [
        'input' => ['type', 'placeholder', 'autocomplete', 'inputmode', 'min', 'max', 'step', 'value'],
        'label' => ['for'],
        'th'    => ['scope'],
        'img'   => ['alt', 'loading'],
        'video' => ['preload'],
        'track' => ['kind', 'srclang', 'label'],
    ];

    /** Attributes that are there or not, and the tags that have them. */
    public const BOOLEAN_ATTRIBUTES = [
        'hidden'   => self::TAGS,
        'checked'  => ['input'],
        'disabled' => ['input', 'button'],
        'open'     => ['details'],
        // Nothing plays by itself, so there is no "autoplay".
        'controls'    => ['video'],
        'loop'        => ['video'],
        'muted'       => ['video'],
        'playsinline' => ['video'],
        'default'     => ['track'],
    ];

    /** Attributes that hold an id. */
    private const ID_ATTRIBUTES = [
        'id', 'for', 'aria-activedescendant', 'aria-controls', 'aria-describedby', 'aria-details', 'aria-errormessage',
        'aria-flowto', 'aria-labelledby', 'aria-owns',
    ];

    /** Nothing that asks for passwords or files. */
    private const INPUT_TYPES = ['search', 'text', 'number', 'range', 'checkbox'];

    /** The forms of the CMS that our own elements can show, and their fields. See VisitorTools in the renderer. */
    public const FORMS = ['search' => ['query'], 'login' => ['username', 'password', 'remember'], 'logout' => []];

    /** The pages of the CMS that our own elements can link to. */
    public const PAGES = ['loginPage', 'reset', 'remind', 'register'];

    /** The words that our own elements can take from the language files of the CMS. */
    public const TEXTS = [
        'search', 'languages', 'login', 'logout', 'username', 'password', 'remember', 'reset', 'remind', 'register',
    ];

    /** Attributes with fixed values that only our own elements can have. */
    private const OWN_ATTRIBUTES = ['autocomplete' => ['off', 'username', 'current-password'], 'required' => [true]];

    private const CLASS_NAME = '/^[A-Za-z0-9_-]+$/D';

    /** No hyphens, so that ids that are made from it cannot be the same by accident. */
    private const ID_NAME = '/^[a-z][A-Za-z0-9]{0,39}$/D';

    /** What a setting must hold to be used as an id. Works in PHP and in JavaScript. */
    public const ID_VALUE = '^[A-Za-z][A-Za-z0-9_-]*$';

    private const VARIABLE = '/^--[a-z][a-z0-9]*(-[a-z0-9]+)*$/D';

    private const UNITS = ['px', 'rem', 'em', '%', 'vh', 'vw', 'ms', 's', 'deg', 'fr'];

    /** What a slot can hold: the elements inside this one, or their labels. */
    private const SLOTS = ['children', 'labels'];

    /** Tags that can hold the labels of the elements inside. */
    private const LABEL_PARENTS = ['div', 'nav', 'ul', 'ol'];

    private int $slots = 0;

    /** Where the labels are. With a choice of tags, the same place is checked more than once. */
    private ?string $labels = null;

    /** Whether the check is in the label now, and not in the template. */
    private bool $isLabel = false;

    /** Where the template is inside a loop. Every loop adds its place. */
    private string $loop = '';

    /** @var array<string, array{string, string}> Name => where the id is given, and in which loop. */
    private array $ids = [];

    /** @var list<array{string, string, string}> Name, place and loop of everything that points to an id. */
    private array $references = [];

    /** Whether the template belongs to an element of the page builder itself. */
    private readonly bool $isOwn;

    /** Where "styles" is. With a choice of tags, the same place is checked more than once. */
    private ?string $styled = null;

    /**
     * @param array<string, Setting> $settings The settings that can be used at the current place.
     */
    private function __construct(private array $settings, private readonly bool $hasLabel, bool $isOwn)
    {
        $this->isOwn = $isOwn;
    }

    /**
     * @param array<string, Setting> $settings
     */
    public static function check(
        mixed $template,
        array $settings,
        bool $hasChildren,
        mixed $label = null,
        bool $isOwn = false
    ): void {
        $checker = new self($settings, $label !== null, $isOwn);

        if (!is_array($template) || !array_key_exists('tag', $template)) {
            throw new InvalidDefinition('template must be one tag that contains everything else');
        }

        $checker->node($template, 'template', null, false);

        if ($label !== null) {
            if (!is_array($label) || !array_key_exists('tag', $label)) {
                throw new InvalidDefinition('label must be one tag that contains everything else');
            }

            $checker->isLabel = true;
            $checker->node($label, 'label', null, false);
        }

        $checker->checkReferences();

        if ($checker->labels !== null && !$hasChildren) {
            throw new InvalidDefinition('template has a slot for labels, but the element cannot have children');
        }

        if ($checker->slots !== ($hasChildren ? 1 : 0)) {
            throw new InvalidDefinition($hasChildren
                ? 'template needs exactly one {"slot": "children"}, because the element can have children'
                : 'template has a slot, but the element cannot have children');
        }
    }

    /**
     * @param array<string, Setting> $settings
     */
    private static function hasHtml(array $settings): bool
    {
        return array_filter($settings, static fn (Setting $setting): bool => $setting->type instanceof HtmlType) !== [];
    }

    private function checkReferences(): void
    {
        foreach ($this->references as [$name, $where, $loop]) {
            if (($this->ids[$name][1] ?? null) !== $loop) {
                throw new InvalidDefinition(
                    "$where: no tag in the same loop has the attribute \"id\" with {\"id\": \"$name\"}"
                );
            }
        }
    }

    /**
     * @param bool $isInteractive Whether it is inside a link or a button.
     */
    private function node(mixed $node, string $where, ?string $parentTag, bool $isInteractive): void
    {
        if (!Shape::isObject($node)) {
            throw new InvalidDefinition("$where must be an object");
        }

        if (array_key_exists('if', $node)) {
            Condition::check($node['if'], $this->settings, "$where/if", $this->loop !== '', $this->hasLabel);
        }

        $this->tablePart($node, $where, $parentTag);

        if (($parentTag === 'video') !== (($node['tag'] ?? null) === 'track') && !array_key_exists('each', $node)) {
            throw new InvalidDefinition("$where: a video can only contain the tag track, and nothing else can");
        }

        if (array_key_exists('tag', $node)) {
            $this->tag($node, $where, $isInteractive);

            return;
        }

        if (array_key_exists('each', $node)) {
            $this->each($node, $where, $parentTag, $isInteractive);

            return;
        }

        if (array_key_exists('text', $node) && !($this->isOwn && array_key_exists('siteText', $node))) {
            Shape::object($node, $where, ['text'], ['if']);
            $this->setting($node['text'], "$where/text", [TextType::class, IntegerType::class, EmbedType::class]);

            return;
        }

        if (array_key_exists('icon', $node)) {
            Shape::object($node, $where, ['icon'], ['if']);
            $this->setting($node['icon'], "$where/icon", [IconType::class]);

            return;
        }

        if (($node['slot'] ?? null) === 'labels') {
            $this->labels($node, $where, $parentTag, $isInteractive);

            return;
        }

        if ($this->isOwn && array_key_exists('siteText', $node)) {
            Shape::object($node, $where, ['siteText'], ['text', 'if']);
            $this->siteText($node['siteText'], $node['text'] ?? null, $where);

            return;
        }

        if ($this->isOwn && $node === ['userName' => true]) {
            return;
        }

        // Others learn from the message below what is possible, and that must not be raw HTML.
        if (array_key_exists('html', $node) && self::hasHtml($this->settings)) {
            Shape::object($node, $where, ['html'], ['if']);
            $this->setting($node['html'], "$where/html", [HtmlType::class]);
        } elseif (array_key_exists('menuList', $node) && $this->has(MenuType::class)) {
            Shape::object($node, $where, ['menuList', 'submenus'], ['if']);
            $this->setting($node['menuList'], "$where/menuList", [MenuType::class]);
            $this->setting($node['submenus'], "$where/submenus", [BooleanType::class]);
        } elseif ($this->isOwn && array_key_exists('languageList', $node)) {
            Shape::object($node, $where, ['languageList', 'short'], ['if']);
            $this->setting($node['short'], "$where/short", [BooleanType::class]);

            if (!in_array($node['languageList'], ['list', 'button'], true)) {
                throw new InvalidDefinition("$where/languageList must be \"list\" or \"button\"");
            }
        } elseif (array_key_exists('richText', $node)) {
            Shape::object($node, $where, ['richText'], ['if']);
            $this->setting($node['richText'], "$where/richText", [RichTextType::class]);
        } elseif (($node['slot'] ?? null) === 'children') {
            // Children always belong to the page, so they may not disappear because of a setting.
            Shape::object($node, $where, ['slot']);
            $this->slots++;

            if ($this->loop !== '' || $this->isLabel) {
                throw new InvalidDefinition("$where: the children can only be shown once, so not in a loop or a label");
            }
        } else {
            throw new InvalidDefinition(
                "$where must have one of: tag, text, richText, icon, each, or slot with one of: "
                . implode(', ', self::SLOTS)
            );
        }

        if ($isInteractive || !in_array($parentTag, self::CONTAINERS, true)) {
            throw new InvalidDefinition(
                "$where must be directly inside one of these tags, and not inside a link or button: "
                . implode(', ', self::CONTAINERS)
            );
        }
    }

    /**
     * The place for the labels of the elements inside, for example the tabs above their panels.
     *
     * @param array<string, mixed> $node
     */
    private function labels(array $node, string $where, ?string $parentTag, bool $isInteractive): void
    {
        Shape::object($node, $where, ['slot']);

        if ($this->loop !== '' || $this->isLabel || ($this->labels ?? $where) !== $where) {
            throw new InvalidDefinition("$where: the labels can only be shown once, so not in a loop or a label");
        }

        if ($isInteractive || !in_array($parentTag, self::LABEL_PARENTS, true)) {
            throw new InvalidDefinition("$where must be directly inside one of these tags, and not inside a link or"
                . ' button: ' . implode(', ', self::LABEL_PARENTS));
        }

        $this->labels = $where;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function tablePart(array $node, string $where, ?string $parentTag): void
    {
        if (array_key_exists('each', $node)) {
            // What is repeated is checked on its own.
            return;
        }

        $tag     = is_string($node['tag'] ?? null) ? $node['tag'] : '';
        $parents = self::TABLE[$tag] ?? null;

        if ($parents !== null && !in_array($parentTag, $parents, true)) {
            throw new InvalidDefinition("$where: $tag must be directly inside " . implode(' or ', $parents));
        }

        if ($parents === null && in_array($parentTag, ['table', 'thead', 'tbody', 'tr'], true)) {
            throw new InvalidDefinition("$where: $parentTag can only contain "
                . implode(', ', array_keys(array_filter(
                    self::TABLE,
                    static fn (array $parents): bool => in_array($parentTag, $parents, true)
                ))));
        }
    }

    /**
     * A loop over the entries of a list. Inside, the settings of the entry can be used, and those around it. If both
     * have the same name, the entry comes first.
     *
     * @param array<string, mixed> $node
     */
    private function each(array $node, string $where, ?string $parentTag, bool $isInteractive): void
    {
        Shape::object($node, $where, ['each', 'content'], ['if']);

        $list = $this->setting($node['each'], "$where/each", [ListType::class]);
        assert($list->type instanceof ListType);

        [$settings, $loop] = [$this->settings, $this->loop];
        $this->settings    = $list->type->settings + $settings;
        $this->loop        = $where;

        foreach (Shape::list($node['content'], "$where/content") as $i => $child) {
            $this->node($child, "$where/content/$i", $parentTag, $isInteractive);
        }

        [$this->settings, $this->loop] = [$settings, $loop];
    }

    /**
     * @param array<string, mixed> $node
     */
    private function tag(array $node, string $where, bool $isInteractive): void
    {
        $optional = ['classes', 'attributes', 'variables', 'link', 'content', 'if', 'styles', 'source', 'poster'];
        // Others learn from the message what is possible, and that must not be this.
        $isField  = array_key_exists('field', $node) && $this->has(FieldType::class);

        if ($this->has(MenuType::class)) {
            $optional[] = 'menu';
        }

        if ($this->isOwn) {
            array_push($optional, 'home', 'needs', 'form', 'input', 'page', 'submit');
        }

        Shape::object($node, $where, $isField ? ['tag', 'field', 'fieldLabel'] : ['tag'], $optional);

        $tags = is_array($node['tag']) ? $this->tagMap($node['tag'], "$where/tag") : [$node['tag']];

        foreach ($tags as $tag) {
            if (!in_array($tag, self::TAGS, true) && !($this->isOwn && $tags === ['form'])) {
                throw new InvalidDefinition("$where/tag must be one of: " . implode(', ', self::TAGS));
            }
        }

        if (is_array($node['tag']) && array_intersect($tags, self::SPECIAL) !== []) {
            throw new InvalidDefinition("$where/tag must not choose between other tags and: "
                . implode(', ', self::SPECIAL));
        }

        if ($isInteractive && in_array($tags[0], self::INTERACTIVE, true)) {
            throw new InvalidDefinition("$where: {$tags[0]} must not be inside a link or a button");
        }

        if (array_key_exists('styles', $node)) {
            $this->styles($node['styles'], $where);
        }

        $isLink = $tags === ['a'];
        $isHome = array_key_exists('home', $node);

        $isPage = array_key_exists('page', $node);

        if ($isHome && ($node['home'] !== true || !$isLink || $isPage || array_key_exists('link', $node))) {
            throw new InvalidDefinition("$where: \"home\" must be true, on the tag a, and without \"link\"");
        }

        $this->visitorTools($node, $tags, $where);

        if (array_key_exists('menu', $node)) {
            $this->setting($node['menu'], "$where/menu", [MenuType::class]);
        }

        if (!$isHome && !$isPage && $isLink !== array_key_exists('link', $node)) {
            throw new InvalidDefinition("$where: \"link\" is needed on the tag a, and not allowed on other tags");
        }

        if ($isLink && !$isHome && !$isPage) {
            $this->setting($node['link'], "$where/link", [LinkType::class, ImageType::class, EmbedType::class]);
        }

        $this->source($node, $tags[0], $where);

        if ($isField) {
            $this->field($node, $tags, $where, $isInteractive);
        }

        foreach (Shape::list($node['classes'] ?? [], "$where/classes") as $i => $entry) {
            $this->classEntry($entry, "$where/classes/$i");
        }

        $attributes = $node['attributes'] ?? [];

        if (!Shape::isObject($attributes)) {
            throw new InvalidDefinition("$where/attributes must be an object");
        }

        foreach ($attributes as $name => $value) {
            $this->attribute((string) $name, $value, $tags, "$where/attributes");
        }

        $types = [...self::INPUT_TYPES, ...(($node['input'] ?? null) === 'password' ? ['password'] : [])];

        if ($tags === ['input'] && !in_array($attributes['type'] ?? null, $types, true)) {
            throw new InvalidDefinition("$where: input needs the attribute \"type\" with one of: "
                . implode(', ', self::INPUT_TYPES));
        }

        $variables = $node['variables'] ?? [];

        if (!Shape::isObject($variables)) {
            throw new InvalidDefinition("$where/variables must be an object");
        }

        foreach ($variables as $name => $value) {
            Shape::matching((string) $name, self::VARIABLE, "$where/variables: the name $name");
            $this->variable($value, "$where/variables/$name");
        }

        $content = Shape::list($node['content'] ?? [], "$where/content");

        if ($content !== [] && in_array($tags[0], self::VOID_TAGS, true)) {
            throw new InvalidDefinition("$where: the tag {$tags[0]} cannot have content");
        }

        foreach ($content as $i => $child) {
            // With a choice of tags, content must be allowed in each of them.
            $before = $this->slots;

            foreach ($tags as $tag) {
                $this->slots = $before;
                $this->node($child, "$where/content/$i", $tag, $isInteractive || $isLink || $tag === 'button');
            }
        }
    }

    /**
     * What our own elements can show of the CMS: its forms with their fields, and the pages that belong to them.
     *
     * @param array<string, mixed> $node
     * @param string[]             $tags
     */
    private function visitorTools(array $node, array $tags, string $where): void
    {
        $fields = array_merge(...array_values(self::FORMS));
        $needs  = [...array_keys(self::FORMS), ...$fields, ...self::PAGES, 'languages'];
        $rules  = [
            'form'   => [['form'], array_keys(self::FORMS)],
            'input'  => [['input'], $fields],
            'page'   => [['a'], self::PAGES],
            'submit' => [['button'], [true]],
            'needs'  => [$tags, $needs],
        ];

        foreach ($rules as $key => [$allowed, $values]) {
            if (array_key_exists($key, $node) && ($tags !== $allowed || !in_array($node[$key], $values, true))) {
                throw new InvalidDefinition("$where/$key is not possible here");
            }
        }

        if ($tags === ['form'] && !array_key_exists('form', $node)) {
            throw new InvalidDefinition("$where: the tag form needs \"form\"");
        }

        if (array_key_exists('page', $node) && array_key_exists('link', $node)) {
            throw new InvalidDefinition("$where: \"page\" cannot stand next to \"link\"");
        }
    }

    /**
     * A word of the CMS, and the setting that can replace it.
     */
    private function siteText(mixed $name, mixed $setting, string $where): void
    {
        if (!in_array($name, self::TEXTS, true)) {
            throw new InvalidDefinition("$where/siteText must be one of: " . implode(', ', self::TEXTS));
        }

        if ($setting !== null) {
            $this->setting($setting, "$where: the setting for the text", [TextType::class]);
        }
    }

    /**
     * A custom field of the CMS, which brings any HTML with it. So it needs a tag of its own where that can stand.
     *
     * @param array<string, mixed> $node
     * @param string[]             $tags
     */
    private function field(array $node, array $tags, string $where, bool $isInteractive): void
    {
        $this->setting($node['field'], "$where/field", [FieldType::class]);
        $this->setting($node['fieldLabel'], "$where/fieldLabel", [BooleanType::class]);

        if (array_diff($tags, self::CONTAINERS) !== [] || $isInteractive || isset($node['content'])) {
            throw new InvalidDefinition("$where: a tag with a \"field\" cannot have other content or be inside a link"
                . ' or button, and must be one of: ' . implode(', ', self::CONTAINERS));
        }
    }

    /**
     * @param class-string $type
     */
    private function has(string $type): bool
    {
        foreach ($this->settings as $setting) {
            if ($setting->type instanceof $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * Images, videos and captions get their address from a setting, never from a text.
     *
     * @param array<string, mixed> $node
     */
    private function source(array $node, string $tag, string $where): void
    {
        $isFile = in_array($tag, self::SOURCE_TAGS, true);

        if ($isFile !== array_key_exists('source', $node)) {
            throw new InvalidDefinition("$where: \"source\" is needed on the tags " . implode(', ', self::SOURCE_TAGS)
                . ', and not allowed on other tags');
        }

        if (array_key_exists('poster', $node)) {
            if ($tag !== 'video') {
                throw new InvalidDefinition("$where: only the tag video can have a \"poster\"");
            }

            $this->setting($node['poster'], "$where/poster", [ImageType::class]);
        }

        if (!$isFile) {
            return;
        }

        $setting = $this->setting(
            $node['source'],
            "$where/source",
            [$tag === 'img' ? ImageType::class : FileType::class]
        );
        $accept  = $tag === 'track' ? FileType::CAPTIONS : FileType::VIDEO;

        if ($setting->type instanceof FileType && $setting->type->accept !== $accept) {
            throw new InvalidDefinition("$where/source: the setting $setting->name must accept \"$accept\"");
        }

        if ($tag === 'img' && !isset($node['attributes']['alt'])) {
            throw new InvalidDefinition("$where: img needs the attribute \"alt\". Use \"\" if the image adds nothing"
                . ' to what the texts say');
        }

        if ($tag === 'video' && ($node['attributes']['controls'] ?? null) !== true) {
            throw new InvalidDefinition("$where: video needs the attribute \"controls\" with true");
        }
    }

    /**
     * The tag that gets the spacing, colours and so on of the element, instead of the outermost one.
     */
    private function styles(mixed $value, string $where): void
    {
        if ($value !== true) {
            throw new InvalidDefinition("$where/styles can only be true");
        }

        if ($this->loop !== '' || ($this->styled ?? $where) !== $where) {
            throw new InvalidDefinition("$where/styles: only one tag can have it, and not in a loop");
        }

        $this->styled = $where;
    }

    /**
     * @param array<string, mixed> $tag
     *
     * @return non-empty-list<mixed>
     */
    private function tagMap(array $tag, string $where): array
    {
        Shape::object($tag, $where, ['setting', 'map']);
        $setting = $this->setting($tag['setting'], "$where/setting", [ChoiceType::class, BooleanType::class]);
        $this->map($tag['map'], $setting, "$where/map");

        return array_values(array_unique($tag['map']));
    }

    private function classEntry(mixed $entry, string $where): void
    {
        if (is_string($entry)) {
            Shape::matching($entry, self::CLASS_NAME, $where);

            return;
        }

        $entry = Shape::object($entry, $where, [], ['setting', 'class', 'map', 'if', 'omitBase']);

        if (array_key_exists('if', $entry)) {
            Condition::check($entry['if'], $this->settings, "$where/if", $this->loop !== '', $this->hasLabel);
        }

        if (array_key_exists('class', $entry) === array_key_exists('map', $entry)) {
            throw new InvalidDefinition("$where needs either \"class\" or \"map\"");
        }

        if (!array_key_exists('setting', $entry)) {
            Shape::object($entry, $where, ['class'], ['if']);
            Shape::matching($entry['class'], self::CLASS_NAME, "$where/class");

            return;
        }

        $setting = $this->setting(
            $entry['setting'],
            "$where/setting",
            [ChoiceType::class, BooleanType::class, IntegerType::class],
            true
        );

        if (array_key_exists('omitBase', $entry)) {
            if (!$setting->responsive || $setting->type->problems($entry['omitBase']) !== []) {
                throw new InvalidDefinition("$where/omitBase must be a value of a responsive setting");
            }
        }

        if (array_key_exists('class', $entry)) {
            if ($setting->type instanceof BooleanType) {
                throw new InvalidDefinition("$where: use \"map\" with true and false for a setting that is on or off");
            }

            $this->classPattern($entry['class'], $setting, "$where/class");

            return;
        }

        $this->map($entry['map'], $setting, "$where/map");

        foreach ($entry['map'] as $key => $pattern) {
            if ($pattern !== '') {
                $this->classPattern($pattern, $setting, "$where/map/$key");
            }
        }
    }

    private function classPattern(mixed $pattern, Setting $setting, string $where): void
    {
        $sample = is_string($pattern) ? strtr($pattern, ['{value}' => 'x', '{infix}' => '']) : $pattern;
        Shape::matching($sample, self::CLASS_NAME, $where);

        if ($setting->responsive !== str_contains($pattern, '{infix}')) {
            throw new InvalidDefinition("$where must use {infix} if the setting is responsive, and only then");
        }

        if ($setting->type instanceof BooleanType && str_contains($pattern, '{value}')) {
            throw new InvalidDefinition("$where cannot use {value} for a setting that is on or off");
        }
    }

    /**
     * @param string[] $tags The tags that can have it.
     */
    private function attribute(string $name, mixed $value, array $tags, string $where): void
    {
        $where = "$where/$name";

        if ($this->isOwn && $tags === ['input'] && in_array($value, self::OWN_ATTRIBUTES[$name] ?? [], true)) {
            return;
        }

        if (isset(self::BOOLEAN_ATTRIBUTES[$name])) {
            if (array_diff($tags, self::BOOLEAN_ATTRIBUTES[$name]) !== []) {
                throw new InvalidDefinition("$where is not possible on this tag");
            }

            if ($value !== true) {
                $setting = Shape::object($value, "$where, if it is not true,", ['setting'])['setting'];
                $this->setting($setting, "$where/setting", [BooleanType::class]);
            }

            return;
        }

        if ($name !== 'id' && !in_array($name, self::TAG_ATTRIBUTES[$tags[0]] ?? [], true)) {
            Shape::matching($name, self::ATTRIBUTE, "$where: the name $name");
        }

        $takesId = in_array($name, self::ID_ATTRIBUTES, true);
        $isData  = str_starts_with($name, 'data-');

        if (is_array($value) && array_key_exists('id', $value) && ($takesId || $isData)) {
            $value = Shape::object($value, $where, ['id'], ['if']);

            if (array_key_exists('if', $value)) {
                Condition::check($value['if'], $this->settings, "$where/if", $this->loop !== '', $this->hasLabel);
            }

            $this->id($name, $value['id'], $where);

            return;
        }

        if ($this->isOwn && !$takesId && is_array($value) && array_key_exists('siteText', $value)) {
            Shape::object($value, $where, ['siteText'], ['setting']);
            $this->siteText($value['siteText'], $value['setting'] ?? null, $where);

            return;
        }

        if (is_array($value) && array_key_exists('target', $value) && $isData) {
            $this->target($name, $value, $where);

            return;
        }

        if ($value === ['place' => true] && $isData && $this->hasLabel) {
            return;
        }

        if (is_array($value) && array_key_exists('current', $value) && !$takesId) {
            $this->current(Shape::object($value, $where, ['current'])['current'], $where);

            return;
        }

        if ($name === 'id') {
            $setting = Shape::object($value, $where, ['setting'])['setting'];
            $this->setting($setting, "$where/setting", [TextType::class]);

            return;
        }

        if ($takesId) {
            throw new InvalidDefinition("$where must be {\"id\": …} with a name that a tag has");
        }

        if ($name === 'tabindex' && !in_array($value, ['0', '-1'], true)) {
            throw new InvalidDefinition("$where must be \"0\" or \"-1\", so that the order stays that of the page");
        }

        if ($name === 'scope' && !in_array($value, ['col', 'row'], true)) {
            throw new InvalidDefinition("$where must be \"col\" or \"row\"");
        }

        if ($name === 'autocomplete' && $value !== 'off') {
            throw new InvalidDefinition("$where can only be \"off\"");
        }

        if (is_string($value)) {
            return;
        }

        $value   = Shape::object($value, $where, ['setting'], ['map']);
        $hasMap  = array_key_exists('map', $value);
        $setting = $this->setting(
            $value['setting'],
            "$where/setting",
            $hasMap
                ? [ChoiceType::class, BooleanType::class]
                : [
                    TextType::class, ChoiceType::class, IntegerType::class, ColorType::class, EmbedType::class,
                    ...(str_starts_with($name, 'data-') ? [HtmlType::class] : []),
                ]
        );

        if ($hasMap) {
            $this->map($value['map'], $setting, "$where/map");
        }
    }

    /**
     * An id as Bootstrap wants it, with "#" in front. It can also be one of the element around this one.
     *
     * @param array<string, mixed> $value
     */
    private function target(string $attribute, array $value, string $where): void
    {
        $value = Shape::object($value, $where, ['target'], ['of']);

        if (!array_key_exists('of', $value)) {
            $this->id($attribute, $value['target'], $where);

            return;
        }

        // Which element that will be is not known here.
        if ($value['of'] !== 'parent') {
            throw new InvalidDefinition("$where/of can only be \"parent\"");
        }

        Shape::matching($value['target'], self::ID_NAME, "$where/target");
    }

    /**
     * One text for the element that is shown first, and one for the others.
     */
    private function current(mixed $map, string $where): void
    {
        $map = Shape::object($map, "$where/current", ['true', 'false']);

        if (!$this->hasLabel || !is_string($map['true']) || !is_string($map['false'])) {
            throw new InvalidDefinition("$where/current is only possible in an element with a label, and needs a text"
                . ' for true and for false');
        }
    }

    private function id(string $attribute, mixed $name, string $where): void
    {
        Shape::matching($name, self::ID_NAME, "$where/id");

        if ($attribute !== 'id') {
            $this->references[] = [$name, $where, $this->loop];

            return;
        }

        // With a choice of tags, the same place is checked more than once.
        if (($this->ids[$name][0] ?? $where) !== $where) {
            throw new InvalidDefinition("$where: another tag has the id $name already");
        }

        $this->ids[$name] = [$where, $this->loop];
    }

    private function variable(mixed $value, string $where): void
    {
        $value   = Shape::object($value, $where, ['setting'], ['unit']);
        $hasUnit = array_key_exists('unit', $value);

        $this->setting(
            $value['setting'],
            "$where/setting",
            $hasUnit ? [IntegerType::class] : [IntegerType::class, ChoiceType::class, ColorType::class],
            true
        );

        if ($hasUnit && !in_array($value['unit'], self::UNITS, true)) {
            throw new InvalidDefinition("$where/unit must be one of: " . implode(', ', self::UNITS));
        }
    }

    /**
     * A map must have an answer for every possible value.
     */
    private function map(mixed $map, Setting $setting, string $where): void
    {
        if (!is_array($map) || $map === []) {
            throw new InvalidDefinition("$where must be an object with a text for every value");
        }

        $keys   = array_map('strval', array_keys($map));
        $values = match (true) {
            $setting->type instanceof ChoiceType  => array_map('strval', $setting->type->values()),
            $setting->type instanceof BooleanType => ['true', 'false'],
            default                               => [],
        };

        if (array_filter($map, 'is_string') !== $map) {
            throw new InvalidDefinition("$where must contain only texts");
        }

        if (array_diff($keys, $values, ['*']) !== []) {
            throw new InvalidDefinition("$where has a value that {$setting->name} does not have");
        }

        if (!in_array('*', $keys, true) && ($values === [] || array_diff($values, $keys) !== [])) {
            throw new InvalidDefinition("$where must cover every value of {$setting->name}, or have a \"*\"");
        }
    }

    /**
     * @param class-string[] $types
     */
    private function setting(mixed $name, string $where, array $types, bool $mayBeResponsive = false): Setting
    {
        return Condition::setting($name, $this->settings, $where, $types, $mayBeResponsive);
    }
}
