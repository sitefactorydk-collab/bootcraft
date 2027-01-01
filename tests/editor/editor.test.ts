/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import grapesjs from 'grapesjs';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Host, SaveResult } from '../../packages/editor/src/index';
import { createEditor } from '../../packages/editor/src/index';
import { toComponent } from '../../packages/editor/src/adapter';
import type { Page, PageNode } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import { elements, php, samplePages, translate } from './helpers';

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
  const page = { schemaVersion: 2, root: content };

  return createEditor(container, { page, schema: elements.schema, host });
}

beforeEach(() => {
  container = document.createElement('div');
  document.body.replaceChildren(container);
  answer = (page) => ({ ok: true, page, revision: '' });
  save.mockClear();
  localStorage.clear();
});

/** Presses keys such as "Ctrl+Shift+Z" where the focus is. */
function press(keys: string, target: Element | null = document.activeElement): void {
  const parts = keys.split('+');
  const key = parts.pop() as string;
  const has = (name: string) => parts.includes(name);
  const options = { key, ctrlKey: has('Ctrl'), shiftKey: has('Shift'), altKey: has('Alt') };
  target?.dispatchEvent(new KeyboardEvent('keydown', { ...options, bubbles: true, cancelable: true }));
}

const outline = (nodes: PageNode[]): unknown[] =>
  nodes.map(({ type, props, children }) =>
    children.length > 0 ? { [type]: outline(children) } : (props.text ?? props.label ?? type),
  );
const heading = (text: string) => createNode('heading', elements, { text });
const section = (...children: PageNode[]) => createNode('section', elements, {}, children);
const idsOf = (nodes: PageNode[]): string[] => nodes.flatMap(({ id, children }) => [id, ...idsOf(children)]);
const treeItem = (name: string) =>
  [...container.querySelectorAll<HTMLElement>('[role="treeitem"]')].find(
    (item) => item.querySelector('.bootcraft-layer-name')?.textContent === name,
  ) as HTMLElement;
const canvasEditor = () => grapesjs.editors.at(-1) as (typeof grapesjs.editors)[number];
const pause = (time: number) => new Promise((resolve) => setTimeout(resolve, time));

describe('the editor', () => {
  it('says that a page is not stored yet, if it was made from a text', async () => {
    const page = { schemaVersion: 2, root: [section(heading('From a text'))] };
    const editor = await createEditor(container, { page, schema: elements.schema, host, isUnsaved: true });

    expect(get('.bootcraft-status').textContent).toBe(translate('unsaved'));
    await editor.save();
    expect(save.mock.calls[0]?.[0]).toEqual(page);
    expect(get('.bootcraft-status').textContent).toBe(translate('saved'));
  });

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
    expect(get('.bootcraft-status').textContent).toBe('Saved');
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
      [...container.querySelectorAll<HTMLElement>('.bootcraft-content button')].at(-1)?.click();

      return { editor, props: () => editor.getPage().root[0]?.children[0]?.props as Record<string, unknown> };
    }

    const inPanel = (selector: string) => [...container.querySelectorAll<HTMLElement>(`.bootcraft-panel ${selector}`)];
    const summaries = () => inPanel('.bootcraft-item > summary').map((item) => item.textContent);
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
      expect(get('.bootcraft-message').textContent).toBe('Step added');

      const steps = () => (props().phases as { steps: { label: string }[] }[])[0]?.steps.map(({ label }) => label);
      const up = buttonIn(inPanel('.bootcraft-item').at(-1), 'Move up');
      up.click();
      expect(steps()).toEqual(['Write', 'Call']);
      expect(document.activeElement).toBe(up);
      expect(up.getAttribute('aria-disabled')).toBe('true');
      up.click();
      expect(steps()).toEqual(['Write', 'Call']);

      buttonIn(inPanel('.bootcraft-item .bootcraft-item')[0], 'Duplicate').click();
      type(document.activeElement as HTMLInputElement, 'Copy');
      expect(steps()).toEqual(['Write', 'Copy', 'Call']);
      buttonIn(inPanel('.bootcraft-item .bootcraft-item')[0], 'Delete').click();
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
      expect(get('.bootcraft-panel').textContent).toContain('There can be no more than 5 entries.');
    });

    it('hides settings that have no effect, and keeps their values', async () => {
      const { props } = await openSteps({ gap: 7 });
      const gap = control('Gap').closest('.bootcraft-setting') as HTMLElement;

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
      const groups = () => inPanel('[role="tabpanel"]:not([hidden]) > .bootcraft-group') as HTMLDetailsElement[];

      expect(groups().map((group) => group.querySelector('summary')?.textContent)).toEqual(['Content', 'Design']);
      expect(control('Title').closest('.bootcraft-group')).toBeNull();
      (groups()[1] as HTMLDetailsElement).open = true;
      groups()[1]?.dispatchEvent(new Event('toggle'));
      button('Section').click();
      [...container.querySelectorAll<HTMLElement>('.bootcraft-content button')].at(-1)?.click();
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

    expect(get('.bootcraft-alert').textContent).toContain('Bad <b>link</b>');
    expect(editor.getPage().root[0]?.children[1]?.props.link).toEqual({ url: 'javascript:alert(1)', newTab: false });
    button('Show element').click();
    expect(control<HTMLInputElement>('Link').value).toBe('javascript:alert(1)');
  });

  it('shows what the site has removed, but not over newer changes', async () => {
    const editor = await open(createNode('section', elements, {}, [createNode('heading', elements, { text: 'Old' })]));
    const filtered = (page: Page): SaveResult => {
      const copy = structuredClone(page);
      Object.assign(copy.root[0]?.children[0]?.props ?? {}, { text: 'Filtered' });

      return { ok: true, page: copy, revision: '' };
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
    expect(get('.bootcraft-status').textContent).toBe('Changes not saved');

    answer = filtered;
    await editor.save();
    expect(text()).toBe('Filtered');
    expect(get('.bootcraft-alert').textContent).toContain('removed formatting');
  });

  describe('undo and redo', () => {
    it('takes back every kind of change, and brings it back', async () => {
      const editor = await open(section(heading('A'), heading('B')));
      const states = [editor.getPage()];
      const step = (change: () => void) => {
        change();
        press('Ctrl+/', null);
        states.push(editor.getPage());
      };

      expect(get('[data-action="undo"]').getAttribute('aria-disabled')).toBe('true');
      button('Section').click();
      button('Heading: A').click();
      step(() => type(control('Text'), 'A1'));
      step(() => type(control('Level'), '3'));
      step(() => button('Move down').click());
      step(() => button('Duplicate').click());
      step(() => button('Delete').click());
      step(() => get('[data-type="column"]').click());

      expect(new Set(states.map((state) => JSON.stringify(state))).size).toBe(states.length - 1);

      for (const state of states.slice(0, -1).reverse()) {
        get('[data-action="undo"]').click();
        expect(editor.getPage()).toEqual(state);
      }

      expect(get('[data-action="undo"]').getAttribute('aria-disabled')).toBe('true');

      for (const state of states.slice(1)) {
        press('Ctrl+Shift+Z');
        expect(editor.getPage()).toEqual(state);
      }
    });

    it('takes back a whole word, also inside the field, and keeps the focus there', async () => {
      const editor = await open(section(heading('')));
      const text = () => editor.getPage().root[0]?.children[0]?.props.text;

      button('Section').click();
      button('Heading').click();
      control('Text').focus();

      for (const typed of ['H', 'He', 'Hel']) {
        type(control('Text'), typed);
        await pause(120);
      }

      type(control('Level'), '0');
      control('Text').focus();
      press('Ctrl+z');
      expect(editor.getPage().root[0]?.children[0]?.props).toMatchObject({ text: 'Hel', level: 2 });
      control('Text').focus();
      press('Ctrl+z');
      expect(text()).toBe('');
      expect(control<HTMLInputElement>('Text').value).toBe('');
      expect(document.activeElement).toBe(control('Text'));
      press('Ctrl+y');
      expect(text()).toBe('Hel');
    });

    it('selects the element around what is gone', async () => {
      await open(section(heading('A')));
      button('Section').click();
      get('[data-type="heading"]').click();
      expect(get('h2[tabindex]').textContent).toBe('Heading');
      press('Ctrl+z', document.body);
      expect(get('h2[tabindex]').textContent).toBe('Section');
    });

    it('draws only what is different', async () => {
      await open(section(heading('A'), heading('B')));
      const view = () => canvasEditor().getWrapper()?.getEl() as HTMLElement;
      const [, b] = view().querySelectorAll('h2');

      button('Section').click();
      button('Heading: A').click();
      type(control('Text'), 'A1');
      press('Ctrl+z');
      expect(view().querySelectorAll('h2')[0]?.textContent).toBe('A');
      expect(view().querySelectorAll('h2')[1]).toBe(b);
    });

    it('works for all sample pages', async () => {
      for (const { page } of samplePages().filter((sample) => sample.page.root.length > 0)) {
        container = document.createElement('div');
        document.body.replaceChildren(container);
        const editor = await open(...page.root);
        const before = editor.getPage();
        get('[data-type="section"]').click();
        get('.bootcraft-panel [data-action="delete"]').click();
        canvasEditor().select(canvasEditor().getWrapper()?.components().at(0));
        get('.bootcraft-panel [data-action="delete"]').click();
        press('Ctrl+z');
        expect(editor.getPage()).toEqual(before);
      }
    });
  });

  describe('copy and paste', () => {
    it('gives everything new ids, also on another page', async () => {
      const first = await open(section(heading('A')));
      const [original] = first.getPage().root;
      button('Section').click();
      press('Ctrl+c', document.body);
      expect(get('.bootcraft-message').textContent).toBe('Section copied');

      container = document.createElement('div');
      document.body.replaceChildren(container);
      const second = await open(section(heading('X')));
      press('Ctrl+v', document.body);
      press('Ctrl+v', document.body);
      const { root } = second.getPage();
      expect(outline(root)).toEqual([{ section: ['X'] }, { section: ['A'] }, { section: ['A'] }]);
      const ids = idsOf([original as PageNode, ...root]);
      expect(new Set(ids).size).toBe(ids.length);
      expect(php('save', [JSON.stringify(second.getPage())])).toEqual([JSON.stringify(second.getPage())]);
    });

    it('puts elements only where they may be', async () => {
      const column = createNode('column', elements, {}, [heading('A')]);
      const editor = await open(section(createNode('row', elements, {}, [column])), section(heading('B')));

      button('Section').click();
      button('Row').click();
      button('Column').click();
      press('Ctrl+c', document.body);
      treeItem('Heading: B').querySelector<HTMLElement>('.bootcraft-layer')?.click();
      press('Ctrl+v', document.body);
      expect(outline(editor.getPage().root)).toEqual([
        { section: [{ row: [{ column: ['A'] }] }] },
        { section: ['B', { row: [{ column: ['A'] }] }] },
      ]);
    });

    it('refuses what does not belong here', async () => {
      const editor = await open(section(heading('A')));
      const before = editor.getPage();

      for (const text of ['', '{', '7', '{"type":"gone/away","version":1,"props":{},"children":[]}']) {
        localStorage.setItem('bootcraft-clipboard', text);
        press('Ctrl+v', document.body);
        expect(get('.bootcraft-message').textContent).toBe('There is nothing to paste that fits here.');
      }

      const old = { ...heading('A'), version: 0 };
      const wrong = section(section());

      for (const node of [old, section(old), wrong]) {
        localStorage.setItem('bootcraft-clipboard', JSON.stringify(node));
        press('Ctrl+v', document.body);
      }

      expect(editor.getPage()).toEqual(before);
    });

    it('does not copy elements of a missing add-on, but undo brings them back', async () => {
      const missing = { id: 'm1', type: 'gone/away', version: 3, props: { deep: { a: [] } }, children: [] };
      const editor = await open(section(missing, heading('A')));
      const before = editor.getPage();

      button('Section').click();
      button('Duplicate').click();
      expect(editor.getPage()).toEqual(before);
      press('Ctrl+x', document.body);
      expect(editor.getPage()).toEqual(before);
      expect(get('.bootcraft-message').textContent).toContain('cannot be copied');
      button('Delete').click();
      expect(editor.getPage().root).toEqual([]);
      press('Ctrl+z', document.body);
      expect(editor.getPage()).toEqual(before);
    });
  });

  it('leaves the keys alone while somebody types', async () => {
    const editor = await open(section(heading('A')));
    const before = editor.getPage();
    button('Section').click();
    button('Heading: A').click();

    for (const keys of ['Delete', 'Backspace', 'Ctrl+x', 'Ctrl+d', 'Alt+ArrowUp', 'Escape']) {
      press(keys, control('Text'));
    }

    expect(editor.getPage()).toEqual(before);
    expect(get('h2[tabindex]').textContent).toBe('Heading');
    press('Ctrl+s', control('Text'));
    expect(save).toHaveBeenCalledOnce();
    press('Escape', document.body);
    expect(get('h2[tabindex]').textContent).toBe('Section');
    press('Delete', document.body);
    expect(editor.getPage().root).toEqual([]);
  });

  it('finds elements', async () => {
    await open();
    const search = control<HTMLInputElement>('Search');
    const found = () =>
      [...container.querySelectorAll<HTMLElement>('.bootcraft-elements li')]
        .filter((item) => item.closest('[hidden]') === null)
        .map((item) => item.querySelector('strong')?.textContent);

    expect(found()).toEqual(expect.arrayContaining(['Section', 'Row', 'Column', 'Heading', 'Text', 'Button']));
    type(search, 'HÉAD');
    expect(found()).toContain('Heading');
    expect(found()).not.toContain('Row');
    type(search, 'nothing like this');
    expect(found()).toEqual([]);
    expect(get('.bootcraft-side').textContent).toContain('No element found.');
    press('Escape', search);
    expect(search.value).toBe('');
    expect(found()).toContain('Row');
  });

  describe('the layers', () => {
    it('are a tree for the keyboard', async () => {
      const editor = await open(section(heading('A'), heading('B')), section(heading('C')));
      const [, layers] = container.querySelectorAll<HTMLElement>('[role="tab"]');
      get('[role="tab"]').focus();
      press('ArrowRight');
      expect(document.activeElement).toBe(layers);
      const focused = () => document.activeElement?.querySelector('.bootcraft-layer-name')?.textContent;

      treeItem('Section').focus();
      press('ArrowDown');
      press('ArrowDown');
      expect(focused()).toBe('Heading: B');
      expect(get('h2[tabindex]').textContent).toBe('Heading');
      expect(container.querySelectorAll('[role="treeitem"][aria-selected="true"]')).toHaveLength(1);
      press('Alt+ArrowUp');
      expect(outline(editor.getPage().root)[0]).toEqual({ section: ['B', 'A'] });
      expect(focused()).toBe('Heading: B');
      press('ArrowLeft');
      expect(focused()).toBe('Section');
      press('ArrowLeft');
      expect(document.activeElement?.getAttribute('aria-expanded')).toBe('false');
      press('ArrowDown');
      press('ArrowDown');
      expect(focused()).toBe('Heading: C');
      press('Home');
      press('ArrowRight');
      press('ArrowRight');
      expect(focused()).toBe('Heading: B');
      press('Delete');
      expect(focused()).toBe('Section');
      expect(outline(editor.getPage().root)[0]).toEqual({ section: ['A'] });
      press('End');
      const item = document.activeElement;
      press('Enter');
      expect(document.activeElement).toBe(control('Text'));

      // Typing changes the name, but must not replace the element.
      type(control('Text'), 'D');
      await editor.save();
      expect(treeItem('Heading: D')).toBe(item);
    });
  });

  it('puts a section around what is dropped onto the page itself', async () => {
    const editor = await open(section(heading('A')));
    canvasEditor()
      .getWrapper()
      ?.append(toComponent(heading('B'), elements) as never, { at: 0 });
    await editor.save();
    expect(outline(editor.getPage().root)).toEqual([{ section: ['B'] }, { section: ['A'] }]);
  });

  it('writes on the page', async () => {
    const editor = await open(section(heading('A')));
    const text = () => editor.getPage().root[0]?.children[0]?.props.text;
    const h2 = () => canvasEditor().getWrapper()?.getEl()?.querySelector('h2') as HTMLElement;

    button('Section').click();
    button('Heading: A').click();
    h2().dispatchEvent(new MouseEvent('dblclick', { bubbles: true }));
    expect(h2().hasAttribute('contenteditable')).toBe(true);
    const area = h2();
    area.textContent = 'A\u00a0b <i>';
    area.dispatchEvent(new Event('input', { bubbles: true }));
    expect(text()).toBe('A b <i>');
    expect(h2()).toBe(area);
    expect(control<HTMLInputElement>('Text').value).toBe('A b <i>');
    area.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    expect(h2().hasAttribute('contenteditable')).toBe(false);
    expect(h2().textContent).toBe('A b <i>');
    press('Ctrl+z', document.body);
    expect(text()).toBe('A');
  });

  describe('closing', () => {
    const close = async (answer: string | null) => {
      button('Close').click();
      await pause(0);
      const dialog = container.querySelector('dialog');

      if (answer !== null) {
        [...(dialog?.querySelectorAll('button') ?? [])].find((item) => item.textContent === answer)?.click();
        await pause(0);
      }

      return dialog;
    };

    beforeEach(() => vi.mocked(host.close).mockClear());

    it('does not ask if nothing has changed, also after undo', async () => {
      await open(section(heading('A')));
      button('Section').click();
      button('Duplicate').click();
      press('Ctrl+z', document.body);
      expect(await close(null)).toBeNull();
      expect(host.close).toHaveBeenCalledOnce();
    });

    it('can save, discard or go on', async () => {
      const editor = await open(section(heading('A')));
      button('Section').click();
      button('Duplicate').click();
      await close('Keep editing');
      expect(host.close).not.toHaveBeenCalled();

      answer = () => ({ ok: false, message: 'No', problems: [] });
      await close('Save');
      expect(host.close).not.toHaveBeenCalled();
      expect(get('.bootcraft-alert').textContent).toContain('No');

      answer = (page) => ({ ok: true, page, revision: '' });
      await close('Save');
      expect(save).toHaveBeenLastCalledWith(editor.getPage(), '');
      expect(host.close).toHaveBeenCalledOnce();

      button('Duplicate').click();
      save.mockClear();
      await close('Discard changes');
      expect(save).not.toHaveBeenCalled();
      expect(host.close).toHaveBeenCalledTimes(2);
    });
  });
});

it('the layers show the text of an element, but no default', async () => {
  const video = (props: object) => createNode('video', elements, { ...props });
  await open(section(video({}), video({ title: 'A talk' }), createNode('gallery', elements), heading('Hello')));

  expect(
    ['Video', 'Video: A talk', 'Gallery', 'Heading: Hello'].filter((name) => treeItem(name) === undefined),
  ).toEqual([]);
});
