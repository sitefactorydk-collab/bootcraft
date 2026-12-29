/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import grapesjs from 'grapesjs';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Host, SaveResult } from '../../packages/editor/src/index';
import { createEditor } from '../../packages/editor/src/index';
import type { Page, PageNode } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import { elements, php, translate } from './helpers';

let container: HTMLElement;
let answer: (page: Page) => SaveResult;
const save = vi.fn(async (page: Page): Promise<SaveResult> => answer(page));
const host: Host = {
  translate,
  save,
  canvasStyles: async () => ({ head: '', htmlAttributes: {}, bodyAttributes: {}, rootClass: '' }),
  close: vi.fn(),
};

function get<T extends HTMLElement>(selector: string): T {
  return container.querySelector(selector) as T;
}

function button(text: string): HTMLElement {
  return [...container.querySelectorAll<HTMLElement>('button')].find(
    (item) => item.textContent === text,
  ) as HTMLElement;
}

function control<T extends HTMLElement>(label: string): T {
  const found = [...container.querySelectorAll('label')].find((item) => item.textContent === label) as HTMLLabelElement;

  return found.control as T;
}

function type(input: HTMLInputElement | HTMLSelectElement, value: string): void {
  input.value = value;
  input.dispatchEvent(new Event(input.localName === 'select' ? 'change' : 'input'));
}

async function open(...content: Page['root'][number][]) {
  const page = { schemaVersion: 1, root: content };

  return createEditor(container, { page, schema: elements.schema, host });
}

beforeEach(() => {
  container = document.createElement('div');
  document.body.replaceChildren(container);
  answer = (page) => ({ ok: true, page });
  save.mockClear();
});

describe('the editor', () => {
  it('builds a page that the server accepts, without a mouse', async () => {
    const editor = await open();

    get('[data-type="heading"]').dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }));
    expect(document.activeElement).toBe(control('Text'));
    type(control('Text'), 'Hello');
    type(control('Level'), '0');
    get('[data-type="column"]').click();
    get('[data-type="button"]').click();
    type(control('Label'), 'Go');
    await editor.save();

    const page = save.mock.calls[0]?.[0] as Page;
    const [section] = page.root;
    const [heading, row] = section?.children ?? [];

    expect(page.root).toHaveLength(1);
    expect(heading).toMatchObject({ type: 'heading', props: { text: 'Hello', level: 1 } });
    expect(row).toMatchObject({ type: 'row', children: [{ type: 'column', children: [{ props: { label: 'Go' } }] }] });
    expect(php('save', [JSON.stringify(page)])).toEqual([JSON.stringify(page)]);
    expect(get('.sfpb-status').textContent).toBe('Saved');
  });

  it('gives every drag its own new element', async () => {
    await open();
    const dragged = ['text', 'button', 'button'].map((name) => {
      const event = new Event('dragstart', { bubbles: true });
      get(`[data-type="${name}"]`).dispatchEvent(event);
      const { content } = grapesjs.editors.at(-1)?.getModel().get('dragSource') as { content: { node: PageNode } };

      return content.node;
    });

    expect(dragged.map((node) => node.type)).toEqual(['text', 'button', 'button']);
    expect(new Set(dragged.map((node) => node.id)).size).toBe(3);
  });

  it('moves and deletes elements from the panel', async () => {
    const texts = ['A', 'B'].map((letter) => createNode('heading', elements, { text: letter }));
    const editor = await open(createNode('section', elements, {}, texts));
    const order = () => editor.getPage().root[0]?.children.map(({ props }) => props.text);

    button('Section').click();
    button('Heading: A').click();
    button('Move up').click();
    expect(order()).toEqual(['A', 'B']);
    button('Move down').click();
    expect(order()).toEqual(['B', 'A']);
    expect(document.activeElement).toBe(button('Move down'));
    button('Delete').click();
    expect(order()).toEqual(['B']);
    expect(get('h2[tabindex]').textContent).toBe('Section');
  });

  it('sets values for larger screens in a fixed order, and removes them again', async () => {
    const editor = await open(createNode('section', elements, {}, [createNode('heading', elements, { text: 'A' })]));
    const align = () => JSON.stringify(editor.getPage().root[0]?.children[0]?.props.align);

    button('Section').click();
    button('Heading: A').click();
    type(control('From 992 px'), '2');
    type(control('From 576 px'), '1');
    expect(align()).toBe('{"base":"start","sm":"center","lg":"end"}');
    type(control('From 992 px'), '');
    expect(align()).toBe('{"base":"start","sm":"center"}');
  });

  it('keeps the page and shows the element if the server refuses it', async () => {
    const link = createNode('button', elements, { label: 'Go' });
    const editor = await open(createNode('section', elements, {}, [createNode('heading', elements), link]));
    const problems = [{ path: '/root/0/children/1/props/link', message: 'Bad <b>link</b>' }];
    answer = () => ({ ok: false, message: 'Mistakes', problems });

    button('Section').click();
    button('Button: Go').click();
    type(control('Link'), 'javascript:alert(1)');
    expect(control('Link').getAttribute('aria-invalid')).toBe('true');
    button('Page').click();
    await editor.save();

    expect(get('.sfpb-alert').textContent).toContain('Bad <b>link</b>');
    expect(editor.getPage().root[0]?.children[1]?.props.link).toEqual({ url: 'javascript:alert(1)', newTab: false });
    button('Show element').click();
    expect(control<HTMLInputElement>('Link').value).toBe('javascript:alert(1)');
  });

  it('shows what the site has removed, but not over newer changes', async () => {
    const editor = await open(createNode('section', elements, {}, [createNode('heading', elements, { text: 'Old' })]));
    const filtered = (page: Page): SaveResult => {
      const copy = structuredClone(page);
      Object.assign(copy.root[0]?.children[0]?.props ?? {}, { text: 'Filtered' });

      return { ok: true, page: copy };
    };
    const text = () => editor.getPage().root[0]?.children[0]?.props.text;

    button('Section').click();
    button('Heading: Old').click();
    answer = (page) => {
      type(control('Text'), 'Typed while saving');

      return filtered(page);
    };
    await editor.save();
    expect(text()).toBe('Typed while saving');
    expect(get('.sfpb-status').textContent).toBe('Changes not saved');

    answer = filtered;
    await editor.save();
    expect(text()).toBe('Filtered');
    expect(get('.sfpb-alert').textContent).toContain('removed formatting');
  });
});
