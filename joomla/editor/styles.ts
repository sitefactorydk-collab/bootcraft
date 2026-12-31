/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { CanvasStyles } from '../../packages/editor/src/index';

/**
 * Takes the style sheets from an empty page of the website, so that the preview has the look of its template and
 * exactly the Bootstrap CSS that visitors get. Without an answer, for example because the website is offline, the
 * preview uses Joomla's own Bootstrap.
 */
export async function readStyles(url: string, bootstrapUrl: string): Promise<CanvasStyles> {
  try {
    const response = await fetch(url);
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');

    if (response.ok && page.querySelector('[data-bootcraft-canvas]') !== null) {
      return stylesOf(page, response.url);
    }
  } catch {
    // Handled below, like any other missing answer.
  }

  const link = document.createElement('link');
  link.rel = 'stylesheet';
  link.href = bootstrapUrl;

  return { head: link.outerHTML, htmlAttributes: {}, bodyAttributes: {}, rootClass: '' };
}

export function stylesOf(page: Document, address: string): CanvasStyles {
  // Joomla loads some style sheets late, by a script that does not run in the preview.
  const selector = 'link[rel~="stylesheet"], link[rel="lazy-stylesheet"], style';
  const base = page.createElement('base');
  base.href = address;

  const head = [...page.head.querySelectorAll<HTMLElement>(selector)].filter(
    (element) => element.closest('noscript') === null,
  );
  const html = head.map((element) => {
    if (element.localName === 'link') {
      element.setAttribute('rel', 'stylesheet');
      element.removeAttribute('onload');
    }

    return element.outerHTML;
  });

  return {
    head: [base.outerHTML, ...html].join('\n'),
    htmlAttributes: attributesOf(page.documentElement),
    bodyAttributes: attributesOf(page.body),
    rootClass: page.querySelector('[data-bootcraft-canvas]')?.className ?? '',
  };
}

/** Templates use these to choose colours and the reading direction. */
function attributesOf(element: Element): Record<string, string> {
  const wanted = [...element.attributes].filter(({ name }) => /^(class|lang|dir|data-.+)$/.test(name));

  return Object.fromEntries(wanted.map(({ name, value }) => [name, value]));
}
