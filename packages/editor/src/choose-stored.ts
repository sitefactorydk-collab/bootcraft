/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { ask } from './dialog';
import { h, uniqueId } from './dom';
import type { CanvasStyles, StoredPage, Translate } from './host';
import { PagePreview } from './page-preview';

export interface StoredEntry {
  /** Entries of the same group stand next to each other. */
  group?: string;
  title: string;
  details: string;
  read(): Promise<StoredPage>;
  /** Left out if the user may not delete it. */
  remove?(): Promise<void>;
}

interface Options {
  title: string;
  /** The text of the button that takes the chosen entry. */
  action: string;
  list(): Promise<{ help: string; entries: StoredEntry[] }>;
  /** Why this one cannot be used, or null if it can. */
  check?(stored: StoredPage): string | null;
}

/**
 * Lets the user choose a version, a saved section or a template, with a preview of each.
 *
 * @returns What was chosen, or null if the user has closed the dialog.
 */
export async function chooseStored(
  container: HTMLElement,
  translate: Translate,
  styles: CanvasStyles,
  options: Options,
): Promise<{ entry: StoredEntry; stored: StoredPage } | null> {
  const help = h('p', { class: 'bootcraft-help' });
  const list = h('div', { class: 'bootcraft-choices', role: 'radiogroup', 'aria-label': options.title });
  const status = h('p', { class: 'bootcraft-help', role: 'status' });
  const alert = h('p', { class: 'bootcraft-error', role: 'alert' });
  const preview = new PagePreview(translate('preview'), styles);
  const removeButton = h('button', { type: 'button', hidden: true, click: () => void remove() });
  const name = uniqueId();

  let entries: StoredEntry[] = [];
  let chosen: StoredEntry | null = null;
  let stored: StoredPage | null = null;
  let isSure = false;

  const failed = (error: unknown) => {
    status.textContent = '';
    alert.textContent = error instanceof Error ? error.message : String(error);
  };

  async function choose(entry: StoredEntry | null): Promise<void> {
    chosen = entry;
    stored = null;
    isSure = false;
    alert.textContent = '';
    removeButton.hidden = entry?.remove === undefined;
    removeButton.textContent = translate('deleteStored');
    status.textContent = entry === null ? '' : translate('loading');

    try {
      const found = entry === null ? null : await entry.read();

      // The user may have gone on to another one.
      if (chosen === entry) {
        await preview.show(found);
        stored = found;
        status.textContent = '';
        alert.textContent = found === null ? '' : (options.check?.(found) ?? '');
      }
    } catch (error) {
      if (chosen === entry) {
        await preview.show(null);
        failed(error);
      }
    }
  }

  async function remove(): Promise<void> {
    const entry = chosen;

    if (entry?.remove === undefined) {
      return;
    }

    if (!isSure) {
      isSure = true;
      removeButton.textContent = translate('deleteStoredSure');

      return;
    }

    try {
      await entry.remove();
    } catch (error) {
      failed(error);

      return;
    }

    entries = entries.filter((item) => item !== entry);
    render();
    await choose(entries[0] ?? null);
    status.textContent = translate('sectionDeleted', entry.title);
    list.querySelector('input')?.focus();
  }

  function render(): void {
    const groups = [...new Set(entries.map(({ group }) => group))];

    list.replaceChildren(
      ...groups.flatMap((group) => [
        ...(group === undefined ? [] : [h('h3', {}, group)]),
        ...entries
          .filter((entry) => entry.group === group)
          .map((entry) =>
            h(
              'label',
              {},
              h('input', { type: 'radio', name, checked: entry === entries[0], change: () => void choose(entry) }),
              h('span', {}, h('strong', {}, entry.title), h('span', { class: 'bootcraft-description' }, entry.details)),
            ),
          ),
      ]),
    );
  }

  const answer = ask(
    container,
    options.title,
    [
      help,
      h('div', { class: 'bootcraft-choose' }, list, preview.element),
      h('div', { class: 'bootcraft-choose-more' }, status, alert, removeButton),
    ],
    [
      {
        text: options.action,
        value: true,
        isPrimary: true,
        before: async () => stored !== null && (options.check?.(stored) ?? null) === null,
      },
      { text: translate('cancel'), value: false },
    ],
    'bootcraft-wide',
  );

  status.textContent = translate('loading');

  try {
    const found = await options.list();
    help.textContent = found.help;
    entries = found.entries;
    render();
    // The button in the dialog had the focus until there was something to choose.
    list.querySelector('input')?.focus();
    await choose(entries[0] ?? null);
  } catch (error) {
    failed(error);
  }

  return (await answer) === true && chosen !== null && stored !== null ? { entry: chosen, stored } : null;
}
