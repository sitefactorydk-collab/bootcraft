/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { h, uniqueId } from './dom';

interface Choice<T> {
  text: string;
  value: T;
  isPrimary?: boolean;
}

/**
 * Asks something in front of everything else. The browser keeps the focus inside, and gives it back afterwards.
 *
 * @returns The value of the button, or null if the user closed the dialog with Escape.
 */
export function ask<T>(
  container: HTMLElement,
  title: string,
  content: (Node | string)[],
  choices: Choice<T>[],
): Promise<T | null> {
  return new Promise((resolve) => {
    let answer: T | null = null;
    const id = uniqueId();
    const dialog = h(
      'dialog',
      {
        class: 'sfpb-dialog',
        'aria-labelledby': id,
        close: () => {
          dialog.remove();
          resolve(answer);
        },
      },
      h('h2', { id }, title),
      ...content,
      h(
        'div',
        { class: 'sfpb-actions' },
        ...choices.map(({ text, value, isPrimary }) =>
          h(
            'button',
            {
              type: 'button',
              class: isPrimary === true ? 'sfpb-primary' : undefined,
              autofocus: isPrimary,
              click: () => {
                answer = value;
                dialog.close();
              },
            },
            text,
          ),
        ),
      ),
    );

    container.append(dialog);
    dialog.showModal();
  });
}
