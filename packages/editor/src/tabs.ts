/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { h, uniqueId } from './dom';

interface Tab {
  title: string;
  content: HTMLElement[];
  onShow?: () => void;
}

/** Tabs as the ARIA guide describes them: the arrow keys change the tab, and Tab goes into it. */
export function tabs(label: string, items: Tab[], first = 0): HTMLElement[] {
  const made = items.map(({ title, content, onShow }) => {
    const id = uniqueId();
    const panel = h(
      'div',
      { role: 'tabpanel', class: 'bootcraft-tabpanel', id: uniqueId(), 'aria-labelledby': id },
      ...content,
    );
    const tab = h(
      'button',
      { type: 'button', role: 'tab', id, 'aria-controls': panel.id, click: () => show(tab), keydown: onKey },
      title,
    );

    return { tab, panel, onShow };
  });

  function show(shown: HTMLElement): void {
    for (const { tab, panel, onShow } of made) {
      const isShown = tab === shown;
      tab.setAttribute('aria-selected', String(isShown));
      tab.tabIndex = isShown ? 0 : -1;
      panel.hidden = !isShown;

      if (isShown) {
        onShow?.();
      }
    }
  }

  function onKey(event: KeyboardEvent): void {
    const from = made.findIndex(({ tab }) => tab === event.currentTarget);
    const to = { ArrowRight: from + 1, ArrowLeft: from - 1, Home: 0, End: made.length - 1 }[event.key];

    if (to !== undefined) {
      const next = made.at(to % made.length)?.tab as HTMLElement;
      event.preventDefault();
      show(next);
      next.focus();
    }
  }

  show(made[first]?.tab as HTMLElement);

  return [
    h('div', { role: 'tablist', class: 'bootcraft-tabs', 'aria-label': label }, ...made.map(({ tab }) => tab)),
    ...made.map(({ panel }) => panel),
  ];
}
