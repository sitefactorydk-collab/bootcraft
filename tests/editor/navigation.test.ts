/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import grapesjs from 'grapesjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Host, Navigation } from '../../packages/editor/src/index';
import { createEditor } from '../../packages/editor/src/index';
import type { Page } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import { elements, navigation, translate } from './helpers';

async function open(menu: string, own?: Navigation) {
  const container = document.createElement('div');
  document.body.replaceChildren(container);
  const host: Host = {
    translate,
    save: async (page) => ({ ok: true as const, page, revision: '' }),
    canvasStyles: async () => ({ head: '', htmlAttributes: {}, bodyAttributes: {}, rootClass: '' }),
    close: () => undefined,
    ...(own === undefined ? {} : { navigation: own }),
  };
  const page: Page = {
    schemaVersion: 2,
    root: [createNode('section', elements, {}, [createNode('menu', elements, { menu })])],
  };
  const editor = await createEditor(container, { page, schema: elements.schema, host });
  const canvas = grapesjs.editors.at(-1);
  const element = canvas?.getWrapper()?.components().at(0).components().at(0);
  canvas?.select(element);

  return {
    container,
    editor,
    html: () => element?.getEl()?.innerHTML ?? '',
    select: container.querySelector('[data-setting="menu"] select') as HTMLSelectElement,
  };
}

describe('menus', () => {
  afterEach(() => vi.clearAllMocks());

  it('can be chosen from a list, and are shown at once', async () => {
    const { editor, html, select } = await open('', navigation);

    expect([...select.options].map(({ text }) => text)).toEqual(['Choose a menu', 'Main Menu', 'Empty']);
    expect(html()).not.toContain('Team');
    select.value = 'mainmenu';
    select.dispatchEvent(new Event('change'));
    expect(editor.getPage().root[0]?.children[0]?.props.menu).toBe('mainmenu');
    await vi.waitFor(() => expect(html()).toContain('Team'));
  });

  it('stay chosen after they are deleted', async () => {
    const { editor, select } = await open('gone', navigation);

    expect(select.selectedOptions[0]?.text).toBe('gone (not available)');
    expect(editor.getPage().root[0]?.children[0]?.props.menu).toBe('gone');
  });

  it('say why there is nothing to choose', async () => {
    expect((await open('', { home: '/', menus: [] })).container.textContent).toContain(
      'This website has no menus yet.',
    );
    expect((await open('')).container.textContent).toContain('This website has no menus yet.');
  });
});
