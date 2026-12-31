/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Tools } from './controls';
import { settingsForm } from './controls';
import { ask } from './dialog';
import { h } from './dom';
import type { DesignResult } from './host';
import { newId } from './page';
import type { Design, DesignEntry, Props } from './schema';

/**
 * Lets the user change the global colours and fonts. They belong to the website and not to the page, so they are saved
 * on their own, and undo does not reach them.
 *
 * @returns What is saved now, or null if the user has cancelled.
 */
export async function changeDesign(
  container: HTMLElement,
  design: Design,
  save: (design: Design) => Promise<DesignResult>,
  tools: Tools,
): Promise<{ design: Design; css: string } | null> {
  const { translate, schema } = tools;
  const values: Props = structuredClone({ ...design });
  const alert = h('div', { role: 'alert', class: 'bootcraft-error' });
  // Screen readers do not read what is behind the dialog.
  const status = h('p', { role: 'status', class: 'bootcraft-help' });
  let saved: { design: Design; css: string } | null = null;

  const store = async (): Promise<boolean> => {
    alert.replaceChildren();
    const result = await save({
      colors: withIds(values.colors as DesignEntry[]),
      fonts: withIds(values.fonts as DesignEntry[]),
    });

    if (result.ok) {
      saved = result;
    } else {
      alert.append(h('p', {}, result.message), ...result.problems.map(({ message }) => h('p', {}, message)));
    }

    return result.ok;
  };

  await ask(
    container,
    translate('colorsAndFonts'),
    [
      h('p', { class: 'bootcraft-help' }, translate('designHelp')),
      // A global colour cannot refer to another one, so these controls do not get the list of them.
      ...settingsForm(schema.design, [], values, (name, value) => (values[name] = value), {
        ...tools,
        design: undefined,
        texts: undefined,
        announce: (message) => (status.textContent = message),
      }),
      status,
      alert,
    ],
    [
      { text: translate('save'), value: true, isPrimary: true, before: store },
      { text: translate('cancel'), value: false },
    ],
  );

  return saved;
}

/** Pages refer to the id, so it never changes. New entries have none yet, and copies have that of the original. */
function withIds(entries: DesignEntry[]): DesignEntry[] {
  const used = new Set<string>();

  return entries.map((entry) => {
    const id = entry.id === undefined || used.has(entry.id) ? newId() : entry.id;
    used.add(id);

    return { ...entry, id };
  });
}
