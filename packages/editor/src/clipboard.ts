/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { TextKey } from './host';
import type { PageNode } from './page';
import { defaults, isUnavailable, newId } from './page';
import type { Elements } from './schema';

const KEY = 'bootcraft-clipboard';

/** For browsers that do not let websites store anything. */
let memory: string | null = null;

/**
 * Remembers an element in the browser, so that it can also be pasted into other pages of the website. It is not the
 * clipboard of the computer: a website may not read that one when a button is pressed.
 */
export function copy(node: PageNode): void {
  memory = JSON.stringify(node);

  try {
    localStorage.setItem(KEY, memory);
  } catch {
    // Pasting still works in this window.
  }
}

/** A new copy of the element that was copied last, or null if there is none that can be used here. */
export function paste(elements: Elements): PageNode | null {
  let text = memory;

  try {
    text = localStorage.getItem(KEY);
  } catch {
    // See above.
  }

  try {
    return usable(JSON.parse(text ?? 'null'), elements);
  } catch {
    return null;
  }
}

/** The same element with everything inside, but with new ids. */
export function copyOf(node: PageNode): PageNode {
  return { ...node, id: newId(), children: node.children.map(copyOf) };
}

/**
 * Why the element cannot be copied, or null if it can. One that is not available here belongs to its place and its id:
 * only the website can say what it is. A copy of raw HTML would be new raw HTML.
 */
export function whyNotCopy(node: PageNode, elements: Elements): TextKey | null {
  if (isUnavailable(node, elements)) {
    return 'cannotCopy';
  }

  if (elements.isLocked(node.type)) {
    return 'cannotCopyHtml';
  }

  return node.children.map((child) => whyNotCopy(child, elements)).find((reason) => reason !== null) ?? null;
}

/**
 * What was copied may be from an older version of an element, or from an add-on that has been removed since. The page
 * would then hold something that the preview cannot show.
 */
function usable(value: unknown, elements: Elements): PageNode | null {
  if (value === null || typeof value !== 'object') {
    return null;
  }

  const { type, version, props, styles, children } = value as Partial<PageNode>;
  const definition = elements.get(String(type));

  if (
    definition === undefined ||
    elements.isLocked(definition.type) ||
    definition.version !== version ||
    !Array.isArray(children)
  ) {
    return null;
  }

  const inside = children.map((child) => usable(child, elements));

  if (inside.some((child) => child === null || !elements.allows(definition.type, child.type))) {
    return null;
  }

  return {
    id: newId(),
    type: definition.type,
    version,
    props: { ...defaults(definition.settings), ...props },
    ...(styles === undefined ? {} : { styles }),
    children: inside as PageNode[],
  };
}
