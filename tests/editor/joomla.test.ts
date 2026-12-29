/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { readFileSync } from 'node:fs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { readStyles } from '../../joomla/editor/styles';
import { TEXTS } from '../../packages/editor/src/index';

const INI = 'joomla/component/administrator/language/en-GB/com_sfpagebuilder.ini';
const URL = 'https://example.com/index.php?option=com_sfpagebuilder&view=canvas';

function answerWith(html: string, ok = true): void {
  vi.stubGlobal('fetch', async () => ({ ok, url: URL, text: async () => html }));
}

afterEach(() => vi.unstubAllGlobals());

describe('the editor in Joomla', () => {
  it('has a translation for every text', () => {
    const ini = readFileSync(INI, 'utf8');
    const found = Object.fromEntries(
      [...ini.matchAll(/^COM_SFPAGEBUILDER_EDITOR_(\w+)="(.*)"$/gm)].map((m) => [m[1], m[2]]),
    );
    // These two belong to Joomla's part.
    delete found.TITLE;
    delete found.NO_ANSWER;
    const keys = Object.entries(TEXTS).map(([key, text]) => [
      key.replace(/[A-Z]/g, (c) => `_${c}`).toUpperCase(),
      text,
    ]);

    expect(found).toEqual(Object.fromEntries(keys));
  });

  it('takes the styles from the template, in their order and without scripts', async () => {
    answerWith(`<html lang="da" dir="rtl" data-bs-theme="dark" onclick="x()"><head>
      <link rel="lazy-stylesheet" href="/a.css"><noscript><link rel="stylesheet" href="/a.css"></noscript>
      <link rel="icon" href="/i.png"><style>:root{}</style><link rel="stylesheet" href="b.css"><script>x()</script>
      </head><body class="site"><div class="page" data-sfpb-canvas></div></body></html>`);
    const styles = await readStyles(URL, '/bootstrap.css');

    expect(styles.head.split('\n')).toEqual([
      `<base href="${URL.replace('&', '&amp;')}">`,
      '<link rel="stylesheet" href="/a.css">',
      '<style>:root{}</style>',
      '<link rel="stylesheet" href="b.css">',
    ]);
    expect(styles.htmlAttributes).toEqual({ lang: 'da', dir: 'rtl', 'data-bs-theme': 'dark' });
    expect(styles.bodyAttributes).toEqual({ class: 'site' });
    expect(styles.rootClass).toBe('page');
  });

  it("uses Joomla's Bootstrap if the website does not answer", async () => {
    const expected = '<link rel="stylesheet" href="/bootstrap.css">';

    answerWith('<html><head><link rel="stylesheet" href="/offline.css"></head><body>Offline</body></html>', false);
    expect((await readStyles(URL, '/bootstrap.css')).head).toBe(expected);
    vi.stubGlobal('fetch', () => Promise.reject(new Error('No connection')));
    expect((await readStyles(URL, '/bootstrap.css')).head).toBe(expected);
  });
});
