/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/** How long it takes in ms. */
const DURATION = 1500;

/**
 * The same text with another number, written in the same way: "1,250+" at 40 % is "500+". Everything but the digits
 * stays where it is, so it does not matter how a language writes numbers.
 *
 * @param part From 0 to 1.
 */
export function countedTo(text: string, part: number): string {
  return text.replace(/\d(?:[\d.,'’\u00a0\u202f ]*\d)?/, (number) => {
    const digits = number.replace(/\D/g, '');
    const now = String(Math.floor(Number(digits) * part)).padStart(digits.length, '0');
    const [, tail = ''] = /[.,](\d+)$/.exec(number) ?? [];
    // Three digits after the last sign are thousands. Any other number of them comes after the decimal point.
    const decimals = tail.length === 3 ? 0 : tail.length;
    const before = digits.length - decimals;
    const leading = Math.min(/^0*/.exec(now)?.[0].length ?? 0, before - 1);
    let at = 0;

    return [...number]
      .filter((sign) => (/\d/.test(sign) ? at++ >= leading : at > leading))
      .map((sign) => (/\d/.test(sign) ? '' : sign))
      .reduce(
        ({ result, next }, sign) =>
          sign === ''
            ? { result: result + (now[next] ?? ''), next: next + 1 }
            : { result: result + sign, next },
        { result: '', next: leading },
      ).result;
  });
}

/** Screen readers always get the real number, and never those in between. */
function count(element: HTMLElement): void {
  const text = element.textContent ?? '';
  const real = document.createElement('span');
  const shown = document.createElement('span');
  real.className = 'visually-hidden';
  real.textContent = text;
  shown.setAttribute('aria-hidden', 'true');
  shown.textContent = countedTo(text, 0);
  element.replaceChildren(real, shown);

  const start = performance.now();
  const step = (now: number) => {
    const time = Math.min(1, Math.max(0, now - start) / DURATION);

    if (time === 1) {
      element.textContent = text;
    } else {
      // Fast at the beginning, and slow at the end.
      shown.textContent = countedTo(text, 1 - (1 - time) ** 3);
      requestAnimationFrame(step);
    }
  };
  requestAnimationFrame(step);
}

if (typeof IntersectionObserver !== 'undefined' && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
  const observer = new IntersectionObserver(
    (entries) => {
      for (const { target, isIntersecting } of entries) {
        if (isIntersecting) {
          observer.unobserve(target);
          count(target as HTMLElement);
        }
      }
    },
    { threshold: 0.5 },
  );
  document.querySelectorAll('.bootcraft-counter-number[data-count="up"]').forEach((number) => observer.observe(number));
}
