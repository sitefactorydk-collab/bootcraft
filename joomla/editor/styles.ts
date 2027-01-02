/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { CanvasStyles } from '../../packages/editor/src/index';

const CANVAS = '[data-bootcraft-canvas]';
const PLACE = '[data-bootcraft-place]';

/**
 * Takes the style sheets from an empty page of the website, so that the preview has the look of its template and
 * exactly the Bootstrap CSS that visitors get. Without an answer, for example because the website is offline, the
 * preview uses Joomla's own Bootstrap.
 *
 * @param aroundUrl For a header or footer: a real page with a place for it. Without an answer, it is shown alone.
 */
export async function readStyles(url: string, bootstrapUrl: string, aroundUrl?: string | null): Promise<CanvasStyles> {
  const around = aroundUrl == null ? null : await read(aroundUrl, PLACE);

  if (around !== null) {
    return { ...stylesOf(around.page, around.url, PLACE), around: around.page.body.innerHTML };
  }

  const isAlone = aroundUrl === undefined ? {} : { isAlone: true };
  const empty = await read(url, CANVAS);

  if (empty !== null) {
    return { ...stylesOf(empty.page, empty.url), ...isAlone };
  }

  const link = document.createElement('link');
  link.rel = 'stylesheet';
  link.href = bootstrapUrl;

  return { head: link.outerHTML, htmlAttributes: {}, bodyAttributes: {}, rootClass: '', ...isAlone };
}

/** A page of the website, or null if it does not have what is needed. */
async function read(address: string, needed: string): Promise<{ page: Document; url: string } | null> {
  try {
    const { ok, url, text } = await answerOf(address);
    const page = new DOMParser().parseFromString(text, 'text/html');

    return ok && page.querySelector(needed) !== null ? { page, url } : null;
  } catch {
    // No connection is like any other missing answer.
    return null;
  }
}

async function answerOf(address: string): Promise<{ ok: boolean; url: string; text: string }> {
  const response = await fetch(address);

  return { ok: response.ok, url: response.url, text: await response.text() };
}

export function stylesOf(page: Document, address: string, root = CANVAS): CanvasStyles {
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
    rootClass: page.querySelector(root)?.className ?? '',
  };
}

/** Templates use these to choose colours and the reading direction. */
function attributesOf(element: Element): Record<string, string> {
  const wanted = [...element.attributes].filter(({ name }) => /^(class|lang|dir|data-.+)$/.test(name));

  return Object.fromEntries(wanted.map(({ name, value }) => [name, value]));
}
