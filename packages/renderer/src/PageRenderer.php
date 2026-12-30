<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

use Sitefactory\SFPageBuilder\Elements\Definition;
use Sitefactory\SFPageBuilder\Elements\Node;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\Registry;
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
        private readonly MediaResolver $media = new PlainMedia()
    ) {
        $this->templates = new TemplateRenderer($links, $media);
        $this->onError   = $onError;
    }

    /**
     * The same for other elements.
     */
    public function with(Registry $registry): self
    {
        return new self($registry, $this->links, $this->outputs, $this->onError, $this->media);
    }

    public function render(Page $page): string
    {
        return $this->nodes($page->root, new PageIds());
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
     * @param Node[] $nodes
     */
    private function nodes(array $nodes, PageIds $ids): string
    {
        $html = [];

        foreach ($nodes as $node) {
            $definition = $node->unavailable === null ? $this->registry->get($node->type) : null;

            if ($definition !== null) {
                $html[] = $this->element($definition, $node, $this->nodes($node->children, $ids), $ids);
            }
        }

        return implode("\n", array_filter($html, static fn (string $part): bool => $part !== ''));
    }

    /**
     * The PHP of an add-on can fail in any way. The rest of the page, and the element itself, must not depend on it.
     */
    private function element(Definition $definition, Node $node, string $children, PageIds $ids): string
    {
        $styles = StyleClasses::of($definition, $node);

        try {
            $output = $this->outputs?->getOutput($node->type);

            if ($output !== null) {
                $context = new ElementContext($node->id, $this->links, $ids, $this->media);
                $props   = $output->prepare($node->props, $context) + $node->props;
                $html    = $this->templates->render($definition, $props, $children, $node->id, $styles);

                return $output->finish($html, $props, $context);
            }
        } catch (Throwable $e) {
            if ($this->onError !== null) {
                ($this->onError)($node->type, $e);
            }
        }

        return $this->templates->render($definition, $node->props, $children, $node->id, $styles);
    }
}
