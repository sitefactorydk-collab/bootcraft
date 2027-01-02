/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { withoutPasswords } from './passwords';

/** Marks where a part of a page, such as a header, belongs on the real page around it. */
const PLACE = 'data-bootcraft-place';

/** What could do something, or load something from other websites. Without JavaScript running, it has no use anyway. */
const REMOVED = 'script, noscript, iframe, frame, object, embed, portal, meta, base, link:not([rel="stylesheet" i])';

const ADDRESSES = ['href', 'xlink:href', 'src', 'action', 'formaction', 'data'];

/**
 * Puts the real page around the part that is being edited. Nothing in it can be clicked, reached with the keyboard or
 * changed.
 *
 * @param root The element that holds the part.
 * @returns The place, or null if the page has none. Then nothing is different.
 */
export function surround(root: HTMLElement, html: string): HTMLElement | null {
  const page = root.ownerDocument;
  const content = page.importNode(cleaned(html), true);
  const place = content.querySelector<HTMLElement>(`[${PLACE}]`);

  if (place === null) {
    return null;
  }

  // Everything beside the place, and beside what is around it.
  for (let element: Node = place; element !== content; element = element.parentNode as Node) {
    for (const other of (element.parentNode as ParentNode).children) {
      other.toggleAttribute('inert', other !== element);
    }
  }

  page.body.prepend(content);
  place.replaceChildren(root);

  return place;
}

/**
 * Banners and buttons that float above the page would hide what is being edited, and nobody could close them here.
 */
export function hideFloating(page: Document): void {
  const view = page.defaultView;

  for (const element of page.querySelectorAll<HTMLElement>('[inert], [inert] *')) {
    if (view?.getComputedStyle(element).position === 'fixed') {
      element.style.setProperty('display', 'none', 'important');
    }
  }
}

function cleaned(html: string): DocumentFragment {
  // Nothing in a template element is loaded or run.
  const template = document.createElement('template');
  template.innerHTML = html;
  template.content.querySelectorAll(REMOVED).forEach((element) => element.remove());

  for (const element of template.content.querySelectorAll('*')) {
    for (const { name, value } of [...element.attributes]) {
      const isScript = ADDRESSES.includes(name) && !/^(https?:|data:image\/|[^:]*([/?#]|$))/i.test(value.trim());

      if (name.startsWith('on') || name.startsWith('data-gjs') || name === 'autofocus' || isScript) {
        element.removeAttribute(name);
      }
    }

    if (element instanceof HTMLMediaElement) {
      element.removeAttribute('autoplay');
    }

    if (element instanceof HTMLTemplateElement) {
      element.remove();
    }
  }

  withoutPasswords(template.content);

  return template.content;
}
