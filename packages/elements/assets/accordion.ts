/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/**
 * If only one item may be open, Bootstrap closes the others. But it overlooks one that is still moving: that one stays
 * open, and its button says that it is closed. So this closes it as soon as the new one is open.
 *
 * The accordion only has an id if its items close each other.
 */
document.addEventListener('shown.bs.collapse', ({ target }) => {
  const item = target instanceof Element ? target.closest('.bootcraft-accordion[id] > .accordion-item') : null;

  if (item === null || (target as Element).parentElement !== item) {
    return;
  }

  for (const other of item.parentElement?.children ?? []) {
    if (other !== item && other.querySelector(':scope > .accordion-collapse.show') !== null) {
      other.querySelector<HTMLElement>(':scope > .accordion-header > .accordion-button')?.click();
    }
  }
});

export {};
