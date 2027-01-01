/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { h, uniqueId } from './dom';
import type { Translate } from './host';
import type { Definition, Elements } from './schema';

interface Actions {
  add(type: string): void;
  startDrag(type: string, event: DragEvent): void;
  endDrag(event: DragEvent): void;
}

/** All elements that can be added, in groups, with a search. */
export function elementList(elements: Elements, translate: Translate, actions: Actions): HTMLElement[] {
  const groups = [
    { title: translate('layoutElements'), has: ({ type }: Definition) => elements.isLayout(type) },
    { title: translate('contentElements'), has: ({ type }: Definition) => !elements.isLayout(type) && !isExtra(type) },
    { title: translate('moreElements'), has: ({ type }: Definition) => !elements.isLayout(type) && isExtra(type) },
  ].map(({ title, has }) => {
    const items = elements
      .all()
      .filter((definition) => has(definition) && elements.isOffered(definition.type))
      .map((definition) => ({
        element: h('li', {}, item(definition, translate, actions)),
        words: simplified(`${definition.title} ${definition.description}`),
      }));

    return {
      items,
      element: h(
        'section',
        {},
        h('h3', {}, title),
        h('ul', { class: 'bootcraft-elements' }, ...items.map((i) => i.element)),
      ),
    };
  });

  const result = h('p', { class: 'bootcraft-help', role: 'status' });
  const search = h('input', {
    type: 'search',
    id: uniqueId(),
    autocomplete: 'off',
    input: () => filter(),
    keydown: (event: KeyboardEvent) => {
      if (event.key === 'Escape' && search.value !== '') {
        event.preventDefault();
        search.value = '';
        filter();
      }
    },
  });

  function filter(): void {
    const wanted = simplified(search.value).split(/\s+/).filter(Boolean);
    let found = 0;

    for (const { items, element } of groups) {
      for (const { element: li, words } of items) {
        li.hidden = !wanted.every((word) => words.includes(word));
        found += li.hidden ? 0 : 1;
      }

      element.hidden = items.every(({ element: li }) => li.hidden);
    }

    result.textContent =
      wanted.length === 0 ? '' : found === 0 ? translate('nothingFound') : translate('elementsFound', String(found));
  }

  filter();

  return [
    h('p', { class: 'bootcraft-help' }, translate('elementsHelp')),
    h(
      'div',
      { class: 'bootcraft-field' },
      h('label', { class: 'bootcraft-label', for: search.id }, translate('search')),
      search,
    ),
    result,
    ...groups.map(({ element }) => element),
  ];
}

/** Elements of add-ons and those made on the website have the name of their maker in front. */
function isExtra(type: string): boolean {
  return type.includes('/');
}

/** "Überschrift" is also found with "uberschrift". */
function simplified(text: string): string {
  return text
    .normalize('NFD')
    .replace(/\p{Mark}/gu, '')
    .toLowerCase();
}

/** Not a button, because Firefox does not let buttons be dragged. */
function item({ type, title, description }: Definition, translate: Translate, actions: Actions): HTMLElement {
  const id = uniqueId();

  return h(
    'div',
    {
      role: 'button',
      tabindex: 0,
      draggable: 'true',
      title: description,
      'aria-label': translate('addElement', title),
      'aria-describedby': id,
      'data-type': type,
      click: () => actions.add(type),
      keydown: (event: KeyboardEvent) => {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          actions.add(type);
        }
      },
      dragstart: (event: DragEvent) => actions.startDrag(type, event),
      dragend: (event: DragEvent) => actions.endDrag(event),
    },
    h('strong', {}, title),
    h('span', { id, class: 'bootcraft-description' }, description),
  );
}
