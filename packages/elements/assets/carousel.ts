/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/**
 * Lets a carousel move by itself. Bootstrap can do that, too, but without a button to stop it, and the slides would go
 * on after the mouse has left them.
 *
 * Bootstrap reacts to its own buttons, so pressing "next" is all that this script does.
 */
function start(carousel: HTMLElement, button: HTMLButtonElement, next: HTMLButtonElement): void {
  const slides = carousel.querySelector<HTMLElement>('.carousel-inner');
  const seconds = Math.max(3, Number(carousel.dataset.seconds) || 7);
  let isMoving = false;
  /** Somebody reads or uses the slides now, so they wait. */
  let hasMouse = false;
  let hasFocus = false;
  let passed = 0;

  const set = (moves: boolean) => {
    isMoving = moves;
    passed = 0;
    button.classList.toggle('is-moving', moves);
    button.setAttribute('aria-label', (moves ? button.dataset.stop : button.dataset.start) ?? '');
    // Screen readers say a new slide only if somebody has asked for it.
    slides?.setAttribute('aria-live', moves ? 'off' : 'polite');
  };

  carousel.addEventListener('pointerenter', ({ pointerType }) => (hasMouse = pointerType === 'mouse'));
  carousel.addEventListener('pointerleave', () => (hasMouse = false));
  carousel.addEventListener('focusin', ({ target }) => (hasFocus = target !== button));
  carousel.addEventListener('focusout', () => (hasFocus = false));
  button.addEventListener('click', () => {
    set(!isMoving);
    // Whoever starts them does not want them to wait for the mouse that has pressed the button.
    hasMouse = false;
  });

  setInterval(() => {
    // Also not while nobody can see them, for example in a closed tab.
    if (!isMoving || hasMouse || hasFocus || document.hidden || carousel.getClientRects().length === 0) {
      return;
    }

    passed += 1;

    if (passed >= seconds) {
      passed = 0;
      next.click();
    }
  }, 1000);

  carousel.addEventListener('slid.bs.carousel', () => (passed = 0));
  set(!matchMedia('(prefers-reduced-motion: reduce)').matches);
}

for (const carousel of document.querySelectorAll<HTMLElement>('.bootcraft-carousel[data-autoplay="on"]')) {
  const button = carousel.querySelector<HTMLButtonElement>(':scope > .bootcraft-carousel-controls > .bootcraft-carousel-play');
  const next = carousel.querySelector<HTMLButtonElement>(':scope > .bootcraft-carousel-controls > .bootcraft-carousel-next');

  if (button !== null && next !== null) {
    start(carousel, button, next);
  }
}

export {};
