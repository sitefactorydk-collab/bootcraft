/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/** Joomla's own functions for its forms. */
declare const Joomla: { submitbutton(task: string, form: string, validate: boolean): void };

/**
 * The buttons in Joomla's form for articles. Both save the article first. The plugin reads "bootcraft_action", and
 * Joomla goes to "return" when the article is saved.
 */
function press(button: HTMLElement): void {
  const form = document.getElementById('item-form');

  if (!(form instanceof HTMLFormElement)) {
    return;
  }

  const action = button.dataset.bootcraftArticle ?? '';
  const fields = { bootcraft_action: action, ...(action === 'open' ? { return: button.dataset.next ?? '' } : {}) };
  const inputs = Object.entries(fields).map(([name, value]) => {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = value;
    form.append(input);

    return input;
  });

  Joomla.submitbutton(action === 'open' ? 'article.save' : 'article.apply', '#item-form', true);

  // The form is sent already, or something in it is missing. Then, the normal buttons must not do this, too.
  inputs.forEach((input) => input.remove());
}

document.addEventListener('click', (event) => {
  const button = event.target instanceof Element ? event.target.closest('[data-bootcraft-article]') : null;

  if (button instanceof HTMLElement) {
    press(button);
  }
});
