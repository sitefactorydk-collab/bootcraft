/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Component, ComponentDefinition } from 'grapesjs';
import type { Page, PageNode } from './page';
import { isUnavailable } from './page';
import { escape } from './rich-text';
import type { Elements } from './schema';

/** The only GrapesJS component type on our pages. What it is, is in its "node" property. */
export const COMPONENT_TYPE = 'bootcraft-element';

/**
 * What a component stands for: everything about the element except the elements inside it, because GrapesJS keeps
 * those. An element that is not available here is kept whole, with what is inside.
 */
export type Content = Omit<PageNode, 'children'> & { unavailable: PageNode | null };

/**
 * Our page format -> GrapesJS. Nothing of GrapesJS is ever stored, so this and toNode() are the whole connection.
 */
export function toComponent(node: PageNode, elements: Elements): ComponentDefinition {
  const { children, ...rest } = node;
  const unavailable = isUnavailable(node, elements);

  return {
    type: COMPONENT_TYPE,
    // GrapesJS writes the name into its label as HTML.
    name: escape(elements.get(node.type)?.title ?? node.type),
    node: { ...rest, unavailable: unavailable ? node : null } satisfies Content,
    components: unavailable ? [] : children.map((child) => toComponent(child, elements)),
  };
}

export function toComponents(page: Page, elements: Elements): ComponentDefinition[] {
  return page.root.map((node) => toComponent(node, elements));
}

/** GrapesJS -> our page format. */
export function toNode(component: Component): PageNode {
  const { id, type, version, props, styles, unavailable } = contentOf(component);

  if (unavailable !== null) {
    return unavailable;
  }

  const children = childrenOf(component).map(toNode);

  return styles === undefined ? { id, type, version, props, children } : { id, type, version, props, styles, children };
}

export function toPage(wrapper: Component, schemaVersion: number): Page {
  return { schemaVersion, root: childrenOf(wrapper).map(toNode) };
}

export function isElement(component: Component | null | undefined): component is Component {
  return component?.get('type') === COMPONENT_TYPE;
}

export function contentOf(component: Component): Content {
  return component.get('node') as Content;
}

export function childrenOf(component: Component): Component[] {
  return component.components().filter(isElement);
}
