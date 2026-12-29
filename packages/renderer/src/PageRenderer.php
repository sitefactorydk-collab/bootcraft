<?php

/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Sitefactory\SFPageBuilder\Renderer;

use Sitefactory\SFPageBuilder\Elements\Node;
use Sitefactory\SFPageBuilder\Elements\Page;
use Sitefactory\SFPageBuilder\Elements\Registry;

/**
 * Renders a page as Bootstrap 5.3 HTML.
 */
final class PageRenderer
{
    private readonly TemplateRenderer $templates;

    public function __construct(private readonly Registry $registry, LinkResolver $links = new PlainLinks())
    {
        $this->templates = new TemplateRenderer($links);
    }

    public function render(Page $page): string
    {
        return $this->nodes($page->root);
    }

    /**
     * Elements are separated by a line break. Browsers show it as a space, which keeps two buttons apart.
     *
     * @param Node[] $nodes
     */
    private function nodes(array $nodes): string
    {
        $html = [];

        foreach ($nodes as $node) {
            $definition = $node->unavailable === null ? $this->registry->get($node->type) : null;

            if ($definition !== null) {
                $html[] = $this->templates->render($definition, $node->props, $this->nodes($node->children));
            }
        }

        return implode("\n", array_filter($html, static fn (string $part): bool => $part !== ''));
    }
}
