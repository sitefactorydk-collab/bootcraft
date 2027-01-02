/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/**
 * A header that stays at the top while the page scrolls. CSS alone could only do this inside the part of the template
 * around the header, which scrolls away.
 *
 * It must never hide what somebody needs: links to a place on the page stop below it, and what gets the focus is moved
 * out from under it. If it would take too much of a small or enlarged screen, it scrolls away like any other header.
 */
const STICKY = '.bootcraft-sticky';
const STUCK = 'bootcraft-stuck';
/** The header may be as high as this part of the window. */
const MAX_SHARE = 1 / 3;
/** Between the header and what would be under it, so that the frame around the focus can be seen, too. */
const GAP = 8;

const root = document.documentElement;
const isLarge = matchMedia('(min-width: 992px)');

/** Where the template itself wants links to stop. */
const ownPadding = parseFloat(getComputedStyle(root).scrollPaddingTop) || 0;

/** How much of it can be seen through: 0 for nothing at all, 1 for a colour that covers everything. */
function opacityOf(color: string): number {
  const alpha = /^rgba\(.*,\s*([\d.]+)\)$|\/\s*([\d.]+%?)\s*\)$/.exec(color);
  const value = alpha?.[1] ?? alpha?.[2];

  return value === undefined ? Number(color !== 'transparent') : parseFloat(value) / (value.endsWith('%') ? 100 : 1);
}

/**
 * The header was made for what is behind it in the template. Above the page, it has to bring that with it, or nobody
 * could read it.
 */
function backgroundOf(element: HTMLElement): { image: string; color: string } {
  const layers: string[] = [];
  let color = '#fff';

  for (let current: HTMLElement | null = element; current !== null; current = current.parentElement) {
    const { backgroundColor, backgroundImage } = getComputedStyle(current);
    const opacity = opacityOf(backgroundColor);

    if (backgroundImage !== 'none') {
      layers.push(backgroundImage);
    }

    if (opacity >= 1) {
      color = backgroundColor;
      break;
    }

    if (opacity > 0) {
      layers.push(`linear-gradient(${backgroundColor}, ${backgroundColor})`);
    }
  }

  return { image: layers.join(', ') || 'none', color };
}

/** Something that does not move with the page, such as a link to skip the menu. */
function isFloating(element: Element): boolean {
  for (let current: Element | null = element; current !== null; current = current.parentElement) {
    if (getComputedStyle(current).position === 'fixed') {
      return true;
    }
  }

  return false;
}

function keepAtTop(place: HTMLElement, content: HTMLElement): void {
  const mode = place.dataset.bootcraftSticky;
  /** Something in the template can make this impossible. Then the header scrolls away. */
  let isPossible = true;
  let isPointer = false;

  const isStuck = () => place.classList.contains(STUCK);
  const set = (name: string, value: string) => place.style.setProperty(`--bootcraft-sticky-${name}`, value);

  const release = () => {
    place.classList.remove(STUCK);
    place.style.height = '';
  };

  const stick = (height: number) => {
    const { left, width } = place.getBoundingClientRect();

    if (!isStuck()) {
      const { image, color } = backgroundOf(place);
      set('image', image);
      set('color', color);
    }

    set('left', `${left}px`);
    set('width', `${width}px`);
    set('height', `${height}px`);
    // What is below must not move up when the header leaves its place.
    place.style.height = `${height}px`;
    place.classList.add(STUCK);

    // For example, a template that moves or blurs the area around it.
    if (Math.abs(content.getBoundingClientRect().top) > 1) {
      isPossible = false;
      release();
    }
  };

  const update = () => {
    const height = content.offsetHeight;
    const isWanted =
      isPossible && height > 0 && height <= innerHeight * MAX_SHARE && (mode === 'always' || isLarge.matches);

    if (isWanted && place.getBoundingClientRect().top < 0) {
      stick(height);
    } else if (isStuck()) {
      release();
    }

    // Also before it is stuck, because a link to a place further down makes it so.
    root.style.scrollPaddingTop = isWanted && isPossible && height + GAP > ownPadding ? `${height + GAP}px` : '';
  };

  /**
   * Moves the page if the header covers what has just got the focus, or if it is further up. Chrome sometimes leaves it
   * there if the page is still moving smoothly to the last one.
   */
  const uncover = (element: Element) => {
    if (!isStuck() || content.contains(element) || document.activeElement !== element) {
      return;
    }

    const { top, bottom, height } = element.getBoundingClientRect();
    const edge = content.getBoundingClientRect().bottom;
    const fits = height + GAP <= innerHeight - edge;

    // Of something higher than the window, a part is enough.
    if (top < edge && (fits || bottom <= edge) && !isFloating(element)) {
      scrollBy({ top: top - edge - GAP, behavior: 'instant' });
    }
  };

  update();
  addEventListener('scroll', update, { passive: true });
  addEventListener('resize', update);
  new ResizeObserver(update).observe(content);

  // With a mouse or finger, the page must not move away under it.
  addEventListener('pointerdown', () => (isPointer = true), true);
  addEventListener('pointerup', () => setTimeout(() => (isPointer = false)), true);
  addEventListener('pointercancel', () => (isPointer = false), true);
  addEventListener('focusin', ({ target }) => {
    if (!isPointer && target instanceof Element) {
      // The browser may still scroll by itself.
      requestAnimationFrame(() => uncover(target));
    }
  });

  // The browser may have gone to the place in the address before it knew about the header.
  const target = document.querySelector(':target');

  if (target !== null && scrollY > 0 && target.getBoundingClientRect().top < content.offsetHeight) {
    target.scrollIntoView({ behavior: 'instant' });
  }
}

// There is only one header on a page.
const place = document.querySelector<HTMLElement>(STICKY);
const content = place?.querySelector<HTMLElement>(':scope > .bootcraft-sticky-content') ?? null;

if (place !== null && content !== null) {
  keepAtTop(place, content);
}

export {};
