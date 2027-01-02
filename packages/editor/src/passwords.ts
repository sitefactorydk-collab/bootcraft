/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/** Marks a field for a password, which is an ordinary one in every preview. */
export const PASSWORD = 'data-bootcraft-password';

/**
 * Browsers fill the password of the person who edits the page into every field for one, also in a preview. An ordinary
 * field looks the same, and stays empty.
 */
export function withoutPasswords(root: ParentNode): void {
  for (const field of root.querySelectorAll('input[type="password" i]')) {
    field.setAttribute('type', 'text');
    field.setAttribute('autocomplete', 'off');
    field.setAttribute(PASSWORD, '');
  }
}
