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

  describe('with settings of an add-on', () => {
    async function openSteps(props = {}) {
      const node = createNode('example/steps', elements, props);
      const editor = await open(createNode('section', elements, {}, [node]));
      button('Section').click();
      [...container.querySelectorAll<HTMLElement>('.sfpb-content button')].at(-1)?.click();

      return { editor, props: () => editor.getPage().root[0]?.children[0]?.props as Record<string, unknown> };
    }

    const inPanel = (selector: string) => [...container.querySelectorAll<HTMLElement>(`.sfpb-panel ${selector}`)];
    const summaries = () => inPanel('.sfpb-item > summary').map((item) => item.textContent);
    const buttonIn = (entry: HTMLElement | undefined, text: string) =>
      [...(entry?.querySelectorAll('button') ?? [])].find((item) => item.textContent === text) as HTMLElement;

    it('fills lists inside lists, with the keyboard alone', async () => {
      const { editor, props } = await openSteps();

      button('Add Phase').click();
      expect((document.activeElement as HTMLInputElement).value).toBe('Phase');
      type(document.activeElement as HTMLInputElement, 'Plan');
      button('Add Step').click();
      type(document.activeElement as HTMLInputElement, 'Call');
      button('Add Step').click();
      type(document.activeElement as HTMLInputElement, 'Write');
      expect(summaries()).toEqual(['1. Plan', '1. Call', '2. Write']);
      expect(get('.sfpb-status').textContent).toBe('Step added');

      const steps = () => (props().phases as { steps: { label: string }[] }[])[0]?.steps.map(({ label }) => label);
      const up = buttonIn(inPanel('.sfpb-item').at(-1), 'Move up');
      up.click();
      expect(steps()).toEqual(['Write', 'Call']);
      expect(document.activeElement).toBe(up);
      expect(up.getAttribute('aria-disabled')).toBe('true');
      up.click();
      expect(steps()).toEqual(['Write', 'Call']);

      buttonIn(inPanel('.sfpb-item .sfpb-item')[0], 'Duplicate').click();
      type(document.activeElement as HTMLInputElement, 'Copy');
      expect(steps()).toEqual(['Write', 'Copy', 'Call']);
      buttonIn(inPanel('.sfpb-item .sfpb-item')[0], 'Delete').click();
      expect(steps()).toEqual(['Copy', 'Call']);
      expect(document.activeElement?.textContent).toBe('1. Copy');

      const page = editor.getPage();
      expect(php('save', [JSON.stringify(page)])).toEqual([JSON.stringify(page)]);
    });

    it('stops at the largest number of entries', async () => {
      const { props } = await openSteps();

      for (let i = 0; i < 7; i++) {
        button('Add Phase').click();
      }

      expect(props().phases).toHaveLength(5);
      expect(button('Add Phase').getAttribute('aria-disabled')).toBe('true');
      expect(get('.sfpb-panel').textContent).toContain('There can be no more than 5 entries.');
    });

    it('hides settings that have no effect, and keeps their values', async () => {
      const { props } = await openSteps({ gap: 7 });
      const gap = control('Gap').closest('.sfpb-setting') as HTMLElement;

      expect(gap.hidden).toBe(false);
      type(control('Accent'), '');
      expect(gap.hidden).toBe(true);
      expect(props()).toMatchObject({ accent: '', gap: 7 });
      type(control('Accent'), '#ABC');
      expect(gap.hidden).toBe(false);
      expect(props().accent).toBe('#aabbcc');
      type(control('Accent'), 'blue');
      expect(control('Accent').getAttribute('aria-invalid')).toBe('true');
      expect(props().accent).toBe('#aabbcc');
    });

    it('shows settings in groups that stay open', async () => {
      await openSteps();
      const groups = () => inPanel('.sfpb-group') as HTMLDetailsElement[];

      expect(groups().map((group) => group.querySelector('summary')?.textContent)).toEqual(['Content', 'Design']);
      expect(control('Title').closest('.sfpb-group')).toBeNull();
      (groups()[1] as HTMLDetailsElement).open = true;
      groups()[1]?.dispatchEvent(new Event('toggle'));
      button('Section').click();
      [...container.querySelectorAll<HTMLElement>('.sfpb-content button')].at(-1)?.click();
      expect(groups().map((group) => group.open)).toEqual([false, true]);
    });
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
