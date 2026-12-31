/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { h, uniqueId } from './dom';

interface Choice<T> {
  text: string;
  value: T;
  isPrimary?: boolean;
  /** Runs first. If the answer is false, the dialog stays open. */
  before?: () => Promise<boolean>;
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
  className = '',
): Promise<T | null> {
  return new Promise((resolve) => {
    let answer: T | null = null;
    const id = uniqueId();
    const dialog = h(
      'dialog',
      {
        class: `bootcraft-dialog ${className}`.trimEnd(),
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
        { class: 'bootcraft-actions' },
        ...choices.map(({ text, value, isPrimary, before }) =>
          h(
            'button',
            {
              type: 'button',
              class: isPrimary === true ? 'bootcraft-primary' : undefined,
              autofocus: isPrimary,
              click: async ({ currentTarget }: MouseEvent) => {
                const button = currentTarget as HTMLButtonElement;

                if (button.getAttribute('aria-disabled') === 'true') {
                  return;
                }

                button.setAttribute('aria-disabled', 'true');
                const mayClose = before === undefined || (await before());
                button.removeAttribute('aria-disabled');

                if (mayClose) {
                  answer = value;
                  dialog.close();
                }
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
