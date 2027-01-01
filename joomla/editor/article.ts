/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/** Joomla's own functions for its forms. */
declare const Joomla: { submitbutton(task: string, form: string, validate: boolean): void };

/** The forms of Joomla that have our buttons. */
const FORMS: Record<string, string> = { article: 'item-form', module: 'module-form' };

/**
 * Saves the article or module first. The plugin reads "bootcraft_action", and Joomla goes to "return" when it is saved.
 */
function submit(kind: string, task: string, fields: Record<string, string>): void {
  const id = FORMS[kind] ?? '';
  const form = document.getElementById(id);

  if (!(form instanceof HTMLFormElement)) {
    return;
  }

  // Joomla's form has a field "return" of its own, and the last one counts.
  const inputs = Object.entries(fields).map(([name, value]) => {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = value;
    form.append(input);

    return input;
  });

  Joomla.submitbutton(`${kind}.${task}`, `#${id}`, true);

  // The form is sent already, or something in it is missing. Then, the normal buttons must not do this, too.
  inputs.forEach((input) => input.remove());
}

document.addEventListener('click', ({ target }) => {
  const button =
    target instanceof Element ? target.closest('[data-bootcraft-open], [data-bootcraft-switch-off]') : null;

  if (!(button instanceof HTMLElement)) {
    return;
  }

  const { bootcraftOpen, next = '' } = button.dataset;

  if (bootcraftOpen === undefined) {
    submit('article', 'apply', { bootcraft_action: 'switch-off' });
  } else {
    submit(bootcraftOpen, 'save', { bootcraft_action: 'open', return: next });
  }
});
