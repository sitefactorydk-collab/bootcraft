<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Administrator\AddOn;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\Database\DatabaseInterface;
use Sitefactory\Bootcraft\Administrator\Element\ElementRepository;
use Sitefactory\Bootcraft\Elements\CustomElement;
use Sitefactory\Bootcraft\Elements\Definition;
use Sitefactory\Bootcraft\Elements\InvalidDefinition;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\Registry;
use Sitefactory\Bootcraft\Elements\Samples;
use Sitefactory\Bootcraft\Renderer\ElementOutput;
use Sitefactory\Bootcraft\Renderer\OutputProvider;
use Sitefactory\Bootcraft\Renderer\PageRenderer;
use Throwable;

defined('_JEXEC') or die;

/**
 * The elements of this site: our own, those of the enabled plugins in the group "bootcraft", and those that were
 * made on the website and approved. docs/add-ons.md describes such a plugin. Its own PHP only runs when one of its
 * elements is shown.
 */
final class AddOns implements OutputProvider
{
    public const GROUP = 'bootcraft';

    private readonly Registry $registry;

    /** @var array<string, string> Type of an element => name of the plugin that brings it. */
    private array $owners = [];

    /** @var array<string, CustomElement> Approved elements that were made on the website. */
    private array $custom = [];

    /** @var list<string> Problems with the files of add-ons, not escaped. */
    private array $problems = [];

    /** @var array<string, OutputProvider|Throwable|null> Name of the plugin => itself, or why it cannot be started. */
    private array $plugins = [];

    public function __construct(private readonly CMSApplicationInterface $app, DatabaseInterface $db)
    {
        $this->registry = Registry::builtIn();

        foreach (self::names() as $name) {
            $this->read($name);
        }

        foreach (ElementRepository::approved($db) as $type => $json) {
            try {
                $element = CustomElement::fromJson($json);
                $this->registry->add($element->definition);
                $this->custom[$type] = $element;
            } catch (InvalidDefinition $e) {
                $this->problems[] = Text::sprintf('COM_BOOTCRAFT_ELEMENT_PROBLEM', $type, $e->getMessage());
            }
        }
    }

    public function getRegistry(): Registry
    {
        return $this->registry;
    }

    /**
     * Joomla would only try once to start a plugin that fails, so this remembers what went wrong.
     *
     * @throws Throwable
     */
    public function getOutput(string $type): ?ElementOutput
    {
        $name = $this->owners[$type] ?? null;

        if ($name === null) {
            return null;
        }

        if (!array_key_exists($name, $this->plugins)) {
            try {
                $this->plugins[$name] = $this->start($name);
            } catch (Throwable $e) {
                $this->plugins[$name] = $e;
            }
        }

        $plugin = $this->plugins[$name];

        return $plugin instanceof Throwable ? throw $plugin : $plugin?->getOutput($type);
    }

    /**
     * Loads the CSS, and for visitors also the JavaScript, that these elements need.
     *
     * @param string[] $types
     */
    public function useFiles(WebAssetManager $assets, array $types, bool $withScripts = true): void
    {
        foreach ($types as $type) {
            $this->useCustom($assets, $type, $withScripts);
            $definition = $this->registry->get($type);

            foreach ($withScripts ? $definition->bootstrap ?? [] : [] as $name) {
                // Joomla's own copy. If a template needs another version, it registers that one under this name.
                $assets->useScript("bootstrap.$name");
            }

            foreach ($definition === null ? [] : $this->files($definition) as [$kind, $file, $path]) {
                if (!is_file($path) || ($kind === 'js' && !$withScripts)) {
                    continue;
                }

                // Some of our own elements share a file. Under two names, the page would get it twice.
                $name    = 'bootcraft.' . (isset($this->owners[$type]) ? $type : strtok($file, '.')) . ".$file";
                $address = $this->folder($type) . "/$file";
                $options = ['version' => (string) filemtime($path)];

                if ($kind === 'css') {
                    $assets->registerAndUseStyle($name, $address, $options);
                } else {
                    $assets->registerAndUseScript($name, $address, $options, ['defer' => true]);
                }
            }
        }
    }

    /**
     * Elements that were made on the website have no files. What they contain was checked when it was read, so it
     * cannot end the tag around it.
     */
    private function useCustom(WebAssetManager $assets, string $type, bool $withScripts): void
    {
        $element = $this->custom[$type] ?? null;
        $name    = ['name' => "bootcraft.$type"];

        if (($element->style ?? '') !== '') {
            $assets->addInlineStyle($element->style, $name);
        }

        if (($element->script ?? '') !== '' && $withScripts) {
            // A module runs when the page is complete, and keeps its names to itself.
            $assets->addInlineScript($element->script, $name, ['type' => 'module']);
        }
    }

    /**
     * Loads the language files of the add-ons, which can translate the texts of their elements.
     */
    public function loadLanguages(): void
    {
        $language = $this->app->getLanguage();

        foreach (array_unique($this->owners) as $name) {
            $extension = 'plg_' . self::GROUP . "_$name";
            $language->load($extension, JPATH_ADMINISTRATOR) || $language->load($extension, self::path($name));
        }
    }

    /**
     * Everything that is wrong with the installed add-ons. This also tries out their PHP.
     *
     * @return string[] Not escaped.
     */
    public function getProblems(): array
    {
        $problems = [];
        $renderer = new PageRenderer($this->registry, outputs: $this, onError: static function (
            string $type,
            Throwable $e
        ) use (&$problems): void {
            $problems[] = self::describe($type, $e);
        });

        foreach (array_keys($this->owners) as $type) {
            $renderer->render(new Page([Samples::example($this->registry->get($type))]));
        }

        return [...$this->problems, ...$problems];
    }

    /**
     * Explains to an administrator what the PHP of an add-on has thrown.
     *
     * @return string Not escaped.
     */
    public static function describe(string $type, Throwable $e): string
    {
        // Only the name of the file, because the whole path is nobody's business.
        $place = basename($e->getFile()) . ':' . $e->getLine();

        return Text::sprintf('COM_BOOTCRAFT_ADDON_OUTPUT_FAILED', $type, $e->getMessage() . " ($place)");
    }

    /**
     * @return string[] The enabled add-ons. If two bring the same type of element, the one that was installed first
     *                  keeps it.
     */
    private static function names(): array
    {
        $plugins = PluginHelper::getPlugin(self::GROUP);
        usort($plugins, static fn (object $a, object $b): int => (int) $a->id <=> (int) $b->id);

        return array_map(static fn (object $plugin): string => $plugin->name, $plugins);
    }

    private function read(string $name): void
    {
        $directory = self::path($name) . '/elements';

        if (!is_dir($directory)) {
            $this->report($name, Text::_('COM_BOOTCRAFT_ADDON_NO_ELEMENTS'));

            return;
        }

        $before = $this->registry->all();
        $this->registry->addDirectory($directory, function (InvalidDefinition $e) use ($name): void {
            $this->report($name, $e->getMessage());
        });

        foreach (array_diff_key($this->registry->all(), $before) as $type => $definition) {
            $this->owners[$type] = $name;

            foreach ($this->files($definition) as [$kind, $file, $path]) {
                if (!is_file($path)) {
                    $missing = 'media/' . $this->folder($type) . "/$kind/$file";
                    $this->report($name, Text::sprintf('COM_BOOTCRAFT_ADDON_MISSING_FILE', $missing));
                }
            }
        }
    }

    private function report(string $name, string $problem): void
    {
        $this->problems[] = Text::sprintf('COM_BOOTCRAFT_ADDON_PROBLEM', $name, $problem);
    }

    private function start(string $name): ?OutputProvider
    {
        // An add-on without PHP is complete, too.
        if (!is_file(self::path($name) . '/services/provider.php')) {
            return null;
        }

        $plugin = $this->app->bootPlugin($name, self::GROUP);

        return $plugin instanceof OutputProvider ? $plugin : null;
    }

    /**
     * @return list<array{string, string, string}> Kind, name and full path of every file that the element needs.
     */
    private function files(Definition $definition): array
    {
        $files = [];

        foreach (['css' => $definition->styles, 'js' => $definition->scripts] as $kind => $names) {
            foreach ($names as $name) {
                $files[] = [$kind, $name, JPATH_ROOT . '/media/' . $this->folder($definition->type) . "/$kind/$name"];
            }
        }

        return $files;
    }

    /**
     * The folder of the element in Joomla's "media" folder.
     */
    private function folder(string $type): string
    {
        return isset($this->owners[$type])
            ? 'plg_' . self::GROUP . "_{$this->owners[$type]}"
            : 'com_bootcraft';
    }

    private static function path(string $name): string
    {
        return JPATH_PLUGINS . '/' . self::GROUP . "/$name";
    }
}
