<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\Bootcraft\Renderer;

use Sitefactory\Bootcraft\Elements\Definition;
use Sitefactory\Bootcraft\Elements\Node;
use Sitefactory\Bootcraft\Elements\Page;
use Sitefactory\Bootcraft\Elements\Registry;
use Throwable;

/**
 * Renders a page as Bootstrap 5.3 HTML.
 */
final class PageRenderer
{
    private readonly TemplateRenderer $templates;

    /** @var null|callable(string, Throwable): void */
    private $onError;

    /**
     * @param OutputProvider|null                    $outputs The PHP of add-ons.
     * @param null|callable(string, Throwable): void $onError Gets the type of an element and what its PHP has thrown.
     */
    public function __construct(
        private readonly Registry $registry,
        private readonly LinkResolver $links = new PlainLinks(),
        private readonly ?OutputProvider $outputs = null,
        ?callable $onError = null,
        private readonly MediaResolver $media = new PlainMedia(),
        private readonly FieldValues $fields = new NoFields(),
        private readonly Navigation $navigation = new NoNavigation(),
        private readonly VisitorTools $tools = new NoVisitorTools()
    ) {
        $this->templates = new TemplateRenderer($links, $media, $fields, $navigation, $tools);
        $this->onError   = $onError;
    }

    /**
     * The same for other elements.
     */
    public function with(Registry $registry): self
    {
        return new self(
            $registry,
            $this->links,
            $this->outputs,
            $this->onError,
            $this->media,
            $this->fields,
            $this->navigation,
            $this->tools
        );
    }

    public function render(Page $page): string
    {
        return $this->nodes($page->root, new PageIds($page->idPrefix))[0];
    }

    /**
     * The CSS for the styles of the elements on this page. It is empty if there are none. It holds only checked
     * values, so it can stand in a style tag.
     */
    public function css(Page $page): string
    {
        return (new StyleRenderer($this->registry, $this->media))->render($page);
    }

    /**
     * Elements are separated by a line break. Browsers show it as a space, which keeps two buttons apart.
     *
     * @param Node[]      $nodes
     * @param string|null $parent The id of the element around them.
     *
     * @return array{string, string} The elements, and their labels.
     */
    private function nodes(array $nodes, PageIds $ids, ?string $parent = null): array
    {
        $html     = [];
        $labels   = '';
        $position = 0;

        foreach ($nodes as $node) {
            $definition = $node->unavailable === null ? $this->registry->get($node->type) : null;

            if ($definition !== null) {
                $inside = $this->nodes($node->children, $ids, $node->id);
                $place  = new Place($parent, $position++);

                [$html[], $label] = $this->element($definition, $node, $inside, $ids, $place);
                $labels          .= $label;
            }
        }

        return [implode("\n", array_filter($html, static fn (string $part): bool => $part !== '')), $labels];
    }

    /**
     * The PHP of an add-on can fail in any way. The rest of the page, and the element itself, must not depend on it.
     *
     * @param array{string, string} $inside The elements inside, and their labels.
     *
     * @return array{string, string} The element and its label.
     */
    private function element(Definition $definition, Node $node, array $inside, PageIds $ids, Place $place): array
    {
        $styles = StyleClasses::of($definition, $node);
        $render = fn (array $props): string
            => $this->templates->render($definition, $props, $inside[0], $node->id, $styles, $place, $inside[1]);
        $label  = fn (array $props): string => $this->templates->label($definition, $props, $node->id, $place);

        try {
            $output = $this->outputs?->getOutput($node->type);

            if ($output !== null) {
                $context = new ElementContext($node->id, $this->links, $ids, $this->media);
                $props   = $output->prepare($node->props, $context) + $node->props;

                return [$output->finish($render($props), $props, $context), $label($props)];
            }
        } catch (Throwable $e) {
            if ($this->onError !== null) {
                ($this->onError)($node->type, $e);
            }
        }

        return [$render($node->props), $label($node->props)];
    }
}
