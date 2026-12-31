/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/**
 * Behind the last window, there would be nothing more to reach with the Tab key. The focus would leave the page, and
 * Escape would not close the window any more. Bootstrap sees the focus here, and brings it back to the start.
 */
const end = document.createElement('span');
end.tabIndex = 0;

/** The windows that have been moved. */
const windows = new WeakSet<Element>();

/**
 * Moves a window to the end of the page when it opens. Bootstrap asks for that: inside other elements, it can be hidden
 * together with them, or stand behind the dark background.
 */
document.addEventListener('show.bs.modal', ({ target }) => {
  if (target instanceof Element && (windows.has(target) || target.matches('.bootcraft-modal > .modal'))) {
    windows.add(target);
    document.body.append(target, end);
  }
});

document.addEventListener('hidden.bs.modal', () => end.remove());

export {};
