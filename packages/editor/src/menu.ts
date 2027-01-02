/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { MenuEntry } from './host';

/**
 * The list of a menu for the preview. It must give the same HTML as MenuRenderer.php.
 *
 * @param id Begins the ids of the lists below.
 */
export function menuList(document: Document, entries: MenuEntry[], id: string, withSubmenus: boolean): Element {
  const make = (tag: string, className: string, attributes: Record<string, string> = {}, ...content: Node[]) => {
    const element = document.createElement(tag);
    Object.entries({ class: className, ...attributes }).forEach(([name, value]) => element.setAttribute(name, value));
    element.append(...content);

    return element;
  };

  const list = (items: MenuEntry[], path: string, attributes = {}): Element =>
    make('ul', 'bootcraft-menu-list', attributes, ...items.map((entry, i) => item(entry, `${path}-${i}`)));

  const item = (entry: MenuEntry, path: string): Element => {
    const title = document.createTextNode(entry.title);
    const element = make('li', `bootcraft-menu-entry${entry.isActive ? ' bootcraft-menu-active' : ''}`);
    const isParent = withSubmenus && entry.entries.length > 0;

    if (entry.url !== '') {
      const attributes = {
        href: entry.url,
        ...(entry.newTab ? { target: '_blank', rel: 'noopener' } : {}),
        ...(entry.isCurrent ? { 'aria-current': 'page' } : {}),
      };
      element.append(make('a', 'bootcraft-menu-link', attributes, title));
    } else if (!isParent) {
      element.append(make('span', 'bootcraft-menu-link', {}, title));
    }

    if (isParent) {
      const arrow = make('span', 'bootcraft-menu-arrow', { 'aria-hidden': 'true' });
      const attributes = { type: 'button', 'aria-expanded': 'false', 'aria-controls': path };
      element.append(
        entry.url === ''
          ? make('button', 'bootcraft-menu-toggle bootcraft-menu-link', attributes, title, arrow)
          : make('button', 'bootcraft-menu-toggle', { ...attributes, 'aria-label': entry.title }, arrow),
        list(entry.entries, path, { id: path }),
      );
    }

    return element;
  };

  return list(entries, id);
}
