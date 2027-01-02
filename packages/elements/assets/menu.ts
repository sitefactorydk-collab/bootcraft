/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/**
 * Opens and closes menus and what is below their entries. They are links and buttons, not the menus of a program, so the
 * Tab key goes through them as through the rest of the page. Escape closes what is open.
 */
const MENU = '.bootcraft-menu';
const OPENER = '.bootcraft-menu-button, .bootcraft-menu-toggle';
const OPEN = ':is(.bootcraft-menu-button, .bootcraft-menu-toggle)[aria-expanded="true"]';
/** Entries beside each other. What is below them opens above the page, so it must get out of the way again. */
const WIDE = 'bootcraft-menu-wide';

const openIn = (area: Element) => [...area.querySelectorAll<HTMLElement>(OPEN)];
const shownBy = (opener: Element) => opener.nextElementSibling as HTMLElement;

function close(openers: HTMLElement[]): void {
  openers.forEach((opener) => opener.setAttribute('aria-expanded', 'false'));
}

/** Whether something lies above the page and hides a part of it. */
const covers = (opener: HTMLElement) => getComputedStyle(shownBy(opener)).position === 'absolute';

function open(opener: HTMLElement): void {
  const siblings = opener.closest('ul')?.querySelectorAll<HTMLElement>(':scope > li > .bootcraft-menu-toggle') ?? [];

  if (covers(opener)) {
    close([...siblings]);
  }

  opener.setAttribute('aria-expanded', 'true');
  keepAllInside(opener.closest(MENU) as Element);
}

/** Also what was open before: a menu gets wider with the entries below another one. */
function keepAllInside(menu: Element): void {
  openIn(menu)
    .filter(covers)
    .forEach((opener) => keepInside(shownBy(opener)));
}

/** Moves what has opened sideways if a part of it would be outside of the window. */
function keepInside(shown: HTMLElement): void {
  shown.style.translate = '';

  if (getComputedStyle(shown).position !== 'absolute') {
    return;
  }

  const gap = 8;
  const { left, right } = shown.getBoundingClientRect();
  const { clientWidth } = document.documentElement;
  const move = left < gap ? gap - left : Math.min(0, clientWidth - gap - right);

  if (move !== 0) {
    shown.style.translate = `${move}px`;
  }
}

/** The style sheet knows at which width a menu gets its button. */
function update(menu: HTMLElement): void {
  const button = menu.querySelector(':scope > .bootcraft-menu-button');
  const hasButton = button !== null && getComputedStyle(button).display !== 'none';
  const isWide = !hasButton && menu.classList.contains('bootcraft-menu-horizontal');

  if (menu.classList.contains(WIDE) !== isWide) {
    close(openIn(menu));
    menu.classList.toggle(WIDE, isWide);
  }

  keepAllInside(menu);
}

const updateAll = () => document.querySelectorAll<HTMLElement>(MENU).forEach(update);

document.addEventListener('click', ({ target }) => {
  const element = target instanceof Element ? target : null;
  const opener = element?.closest<HTMLElement>(OPENER) ?? null;
  const menu = element?.closest(MENU) ?? null;

  // A click somewhere else.
  for (const other of document.querySelectorAll(MENU)) {
    if (other !== menu) {
      close(openIn(other).filter(covers));
    }
  }

  if (opener !== null && menu !== null) {
    if (opener.getAttribute('aria-expanded') === 'true') {
      // With everything that is open inside.
      close([opener, ...openIn(shownBy(opener))]);
    } else {
      open(opener);
    }
  } else if (element?.closest('a') && menu !== null) {
    // It may lead to another place on the same page.
    close(openIn(menu).filter(covers));
  }
});

document.addEventListener('keydown', (event) => {
  const menu = event.target instanceof Element ? event.target.closest(MENU) : null;

  if (event.key !== 'Escape' || menu === null) {
    return;
  }

  // The innermost one around the focus, or that of the button which has it.
  const around = openIn(menu).filter((opener) => opener === event.target || shownBy(opener).contains(event.target as Node));
  const last = around.at(-1);

  if (last !== undefined) {
    close([last, ...openIn(shownBy(last))]);
    last.focus();
    event.stopPropagation();
  }
});

document.addEventListener('focusout', ({ target, relatedTarget }) => {
  const menu = target instanceof Element ? target.closest(MENU) : null;

  // Without a new place, the window itself has lost the focus, or somebody has clicked on a text.
  if (menu !== null && relatedTarget instanceof Node) {
    close(openIn(menu).filter((opener) => covers(opener) && !opener.parentElement?.contains(relatedTarget)));
  }
});

updateAll();
addEventListener('resize', updateAll);

export {};
