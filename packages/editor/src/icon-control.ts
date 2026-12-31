/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Tools } from './controls';
import { h, uniqueId } from './dom';
import { iconSvg } from './template';

/**
 * An icon, chosen from a list with a search. The list is only made when it is opened, because an element can have many
 * of these.
 */
export function iconControl(
  label: string,
  value: string,
  onChange: (value: string) => void,
  tools: Tools,
  describedBy?: string,
): HTMLElement {
  const { translate, schema } = tools;
  const group = uniqueId();
  const labelId = uniqueId();
  const currentId = uniqueId();
  let current = value;

  const chosen = h('span', { class: 'bootcraft-icon-chosen', id: currentId });
  const show = () => {
    const icon = schema.icons.all.find(({ name }) => name === current);
    chosen.replaceChildren(
      ...(icon === undefined ? [] : [iconSvg(document, current, schema) as Element]),
      icon?.title ?? translate('noIcon'),
    );
  };
  show();

  const details = h(
    'details',
    {
      class: 'bootcraft-icons',
      toggle: () => details.open && details.childElementCount === 1 && details.append(...list()),
    },
    h('summary', { 'aria-labelledby': `${labelId} ${currentId}`, 'aria-describedby': describedBy }, chosen),
  );

  function list(): HTMLElement[] {
    const option = (name: string, title: string, words: string) => {
      const input = h('input', {
        type: 'radio',
        name: group,
        value: name,
        'aria-label': title,
        checked: name === current,
        change: () => {
          current = name;
          show();
          onChange(name);
        },
      });
      const picture = iconSvg(document, name, schema);

      return {
        input,
        element: h('label', { title, class: picture === null ? 'bootcraft-icon-none' : '' }, input, picture ?? title),
        words: `${title} ${words}`.toLowerCase(),
      };
    };
    const options = [
      option('', translate('noIcon'), ''),
      ...schema.icons.all.map(({ name, title, words }) => option(name, title, words)),
    ];
    const result = h('p', { class: 'bootcraft-help', role: 'status' });
    const search = h('input', {
      type: 'search',
      autocomplete: 'off',
      'aria-label': translate('searchIcon'),
      placeholder: translate('search'),
      input: () => {
        const wanted = search.value.trim().toLowerCase().split(/\s+/);
        let found = 0;

        for (const { input, element, words } of options) {
          element.hidden = !wanted.every((word) => words.includes(word));
          found += element.hidden ? 0 : 1;
          // In Safari, the Tab key goes only to the chosen one of a group. If that is hidden, it would reach none.
          input.name = element.hidden ? '' : group;
          input.checked = input.value === current;
        }

        result.textContent = search.value.trim() === '' ? '' : translate('elementsFound', String(found));
      },
    });

    return [
      h('div', { class: 'bootcraft-field' }, search),
      result,
      h(
        'div',
        { class: 'bootcraft-icon-list', role: 'radiogroup', 'aria-labelledby': labelId },
        ...options.map(({ element }) => element),
      ),
    ];
  }

  return h('div', { class: 'bootcraft-field' }, h('span', { class: 'bootcraft-label', id: labelId }, label), details);
}
