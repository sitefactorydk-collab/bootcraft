/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { afterEach, describe, expect, it, vi } from 'vitest';
import { readStyles } from '../../joomla/editor/styles';
import { startCanvas } from '../../packages/editor/src/canvas';
import type { Page } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import { hideFloating } from '../../packages/editor/src/surroundings';
import { elements, translate } from './helpers';

const PAGE: Page = {
  schemaVersion: 2,
  root: [createNode('section', elements, {}, [createNode('heading', elements, { text: 'Mine' })])],
};

const AROUND = `
  <a href="#main" id="skip">Skip</a>
  <div class="top"><header class="bar" data-bootcraft-place=""></header><p id="beside">Beside</p></div>
  <main id="main"><h1>Real page</h1></main>`;

async function open(around: string) {
  const container = document.createElement('div');
  document.body.replaceChildren(container);
  const styles = { head: '', htmlAttributes: {}, bodyAttributes: {}, rootClass: 'bar', around };
  const editor = await startCanvas(container, PAGE, elements, styles, translate);

  return { editor, page: editor.Canvas.getDocument() as Document, root: editor.getWrapper()?.getEl() as HTMLElement };
}

describe('a real page around a header', () => {
  it('has the header in its place, and nothing else can be used', async () => {
    const { page, root } = await open(AROUND);

    expect(root.parentElement?.matches('header.bar')).toBe(true);
    expect(root.classList.contains('bar')).toBe(false);
    expect(root.textContent).toContain('Mine');
    expect([...page.querySelectorAll('[inert]')].map(({ id }) => id)).toEqual(
      expect.arrayContaining(['skip', 'beside', 'main']),
    );
    expect(root.closest('[inert]')).toBeNull();
    expect(page.querySelector('h1')?.textContent).toBe('Real page');
  });

  it('is not there if the page has no place for it', async () => {
    const { page, root } = await open('<main>Real page</main>');

    expect(root.classList.contains('bar')).toBe(true);
    expect(page.body.textContent).not.toContain('Real page');
  });

  it('can neither run scripts nor load other websites', async () => {
    const { page } = await open(`${AROUND}
      <script>x()</script><noscript>N</noscript><iframe src="https://example.com"></iframe><object data="/a"></object>
      <base href="https://example.com/"><meta http-equiv="refresh" content="0;url=/x"><template><b>T</b></template>
      <img id="image" src="/a.png" onerror="x()"><svg onload="x()"><script>x()</script></svg>
      <a id="bad" href=" java&#10;script:x()">A</a><a id="good" href="/shop?a:b">B</a>
      <img id="inline" src="data:image/gif;base64,AA"><a id="data" href="data:text/html,x">C</a>
      <input id="field" autofocus data-gjs-type="text"><video id="film" autoplay></video>`);
    const html = page.body.innerHTML;

    for (const wrong of ['x()', 'https://example.com', 'noscript', '<object', '<meta', '<template', 'autofocus']) {
      expect(html, wrong).not.toContain(wrong);
    }

    const attribute = (id: string, name: string) => page.getElementById(id)?.getAttribute(name);
    expect(attribute('image', 'src')).toBe('/a.png');
    expect(attribute('inline', 'src')).toContain('data:image/gif');
    expect(attribute('bad', 'href')).toBeNull();
    expect(attribute('data', 'href')).toBeNull();
    expect(attribute('good', 'href')).toBe('/shop?a:b');
    expect(attribute('field', 'data-gjs-type')).toBeNull();
    expect(attribute('film', 'autoplay')).toBeNull();
  });

  it('has no field that the browser would fill with a password', async () => {
    const { page } = await open(`${AROUND}<form><input name="u"><input id="secret" type="password"></form>`);

    expect(page.querySelector('input[type="password"]')).toBeNull();
    expect(page.getElementById('secret')?.getAttribute('autocomplete')).toBe('off');
  });

  it('has no banners that would cover the header', async () => {
    const { page, root } = await open(`${AROUND}<div id="cookies" style="position: fixed">Cookies</div>`);
    root.style.position = 'fixed';
    hideFloating(page);

    expect(page.getElementById('cookies')?.style.display).toBe('none');
    expect(page.getElementById('main')?.style.display).toBe('');
    expect(root.style.display).toBe('');
  });
});

describe('the page around a header in Joomla', () => {
  afterEach(() => vi.unstubAllGlobals());

  const answer = (pages: Record<string, string>) =>
    vi.stubGlobal('fetch', async (url: string) => ({ ok: url in pages, url, text: async () => pages[url] ?? '' }));
  const empty = '<html><body><div class="page" data-bootcraft-canvas></div></body></html>';
  const real = `<html><head><style>b{}</style></head><body class="home">${AROUND}</body></html>`;

  it('comes with its own styles', async () => {
    answer({ '/empty': empty, '/real': real });
    const styles = await readStyles('/empty', '/bootstrap.css', '/real');

    expect(styles.around).toContain('Real page');
    expect(styles.head).toContain('<style>b{}</style>');
    expect(styles.bodyAttributes).toEqual({ class: 'home' });
    expect(styles.rootClass).toBe('bar');
    expect(styles.isAlone).toBeUndefined();
  });

  it.each([
    ['does not answer', {}, '/real'],
    ['has no place for it', { '/real': empty }, '/real'],
    ['does not exist', {}, null],
  ])('is left out if it %s', async (_, pages, address) => {
    answer({ '/empty': empty, ...pages });
    const styles = await readStyles('/empty', '/bootstrap.css', address);

    expect(styles).toMatchObject({ rootClass: 'page', isAlone: true });
    expect(styles.around).toBeUndefined();
  });

  it('is not missed for a page', async () => {
    answer({ '/empty': empty });
    expect((await readStyles('/empty', '/bootstrap.css')).isAlone).toBeUndefined();
  });
});
