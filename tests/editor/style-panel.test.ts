/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import grapesjs from 'grapesjs';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { DesignResult, Host, Page } from '../../packages/editor/src/index';
import { createEditor } from '../../packages/editor/src/index';
import type { PageNode } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import type { Design, Styles } from '../../packages/editor/src/schema';
import { elements, php, translate } from './helpers';

const BRAND = { id: 'brand', title: 'Brand', value: '#0b6b61' };
const HEADINGS = { id: 'headings', title: 'Headings', stack: 'serif', family: '' };

let container: HTMLElement;
let answer: (design: Design) => DesignResult;
const saveDesign = vi.fn(async (design: Design) => answer(design));
const host: Host = {
  translate,
  save: async (page) => ({ ok: true, page, revision: '' }),
  saveDesign,
  canvasStyles: async () => ({ head: '', htmlAttributes: {}, bodyAttributes: {}, rootClass: '' }),
  close: vi.fn(),
};

const canvasEditor = () => grapesjs.editors.at(-1) as (typeof grapesjs.editors)[number];
const css = (name: string) =>
  canvasEditor().Canvas.getDocument()?.querySelector(`style[data-bootcraft-css="${name}"]`)?.textContent;
const button = (text: string) =>
  [...container.querySelectorAll('button')].find((item) => item.textContent === text) as HTMLButtonElement;
const row = (name: string) => container.querySelector(`[data-setting="style-${name}"]`) as HTMLElement;
const field = <T extends HTMLElement = HTMLInputElement>(name: string, selector = 'input, select') =>
  row(name).querySelector(selector) as T;

function type(input: HTMLInputElement | HTMLSelectElement, value: string): void {
  input.value = value;
  input.dispatchEvent(new Event(input.localName === 'select' ? 'change' : 'input'));
}

async function open(node: PageNode, design: Design = { colors: [BRAND], fonts: [HEADINGS] }) {
  const page: Page = { schemaVersion: 2, root: [createNode('section', elements, {}, [node])] };
  const editor = await createEditor(container, {
    page,
    schema: elements.schema,
    host,
    design: { design, css: ':root{--bootcraft-color-brand:#0b6b61;}' },
  });
  button('Section').click();
  [...container.querySelectorAll<HTMLElement>('.bootcraft-content button')].at(-1)?.click();
  button('Style').click();

  return { editor, styles: () => editor.getPage().root[0]?.children[0]?.styles };
}

const heading = (styles?: Styles): PageNode => ({
  ...createNode('heading', elements, { text: 'Hello' }),
  ...(styles === undefined ? {} : { styles }),
});

beforeEach(() => {
  container = document.createElement('div');
  document.body.replaceChildren(container);
  answer = (design) => ({ ok: true, design, css: ':root{--new:1;}' });
  saveDesign.mockClear();
});

describe('the style panel', () => {
  it('sets, inherits and removes values, and undo works', async () => {
    const { editor, styles } = await open(heading());

    type(field('paddingTop'), '20');
    type(field('size', 'select'), 'md');
    expect(field('paddingTop').value).toBe('');
    expect(field('paddingTop').placeholder).toBe('20');
    type(field('paddingTop'), '60');
    type(field('fontWeight', 'select'), '4');

    expect(styles()).toEqual({ paddingTop: { base: 20, md: 60 }, fontWeight: { md: 700 } });
    expect(css('page')).toBe(php<string[]>('css', [JSON.stringify(editor.getPage())])[0]);
    expect((container.querySelector('.bootcraft-devices select') as HTMLSelectElement).value).toBe('tablet');

    type(field('paddingTop'), '');
    type(field('fontWeight', 'select'), '');
    expect(styles()).toEqual({ paddingTop: { base: 20 } });

    type(field('size', 'select'), 'base');
    type(field('paddingTop'), '');
    expect(styles()).toBeUndefined();
    expect(css('page')).toBe('');

    button('Undo').click();
    expect(styles()).toEqual({ paddingTop: { base: 20 } });
    expect(css('page')).toContain('padding-top:20px');
    expect(row('paddingTop').closest('[hidden]')).toBeNull();
  });

  it('does not take what is not allowed', async () => {
    const { styles } = await open(heading({ paddingTop: { base: 5 } }));

    type(field('paddingTop'), '401');
    expect(row('paddingTop').textContent).toContain('Enter a whole number from 0 to 400.');
    expect(styles()).toEqual({ paddingTop: { base: 5 } });
  });

  it('offers only what the element can have', async () => {
    await open(createNode('row', elements));

    expect(row('marginBottom')).not.toBeNull();
    expect(row('visibility')).not.toBeNull();
    expect(row('paddingTop')).toBeNull();
  });

  it('uses global colours and fonts, and says which are gone', async () => {
    const { styles } = await open(heading({ backgroundColor: { base: 'global:gone' } }));
    const colour = field<HTMLSelectElement>('textColor', 'select');

    expect(row('backgroundColor').textContent).toContain('Deleted colour');
    type(colour, 'global:brand');
    type(field('fontFamily', 'select'), '0');
    expect(styles()).toMatchObject({ textColor: { base: 'global:brand' }, fontFamily: { base: 'global:headings' } });

    // From there, the user can go on with a colour of the element alone.
    type(colour, '');
    expect(styles()?.textColor).toEqual({ base: '#0b6b61' });
  });

  it('says in the layers what is hidden at the size of the preview', async () => {
    await open(heading({ visibility: { base: 'hidden', lg: 'visible' } }));
    const layers = () => container.querySelector('.bootcraft-tree')?.textContent;
    const device = container.querySelector('.bootcraft-devices select') as HTMLSelectElement;

    expect(layers()).not.toContain('hidden at this size');
    type(device, 'tablet');
    expect(layers()).toContain('Heading: Hello (hidden at this size)');
  });

  it('goes back to all screens if the preview is too small for the size that is being changed', async () => {
    await open(heading());
    type(field('size', 'select'), 'xl');
    type(container.querySelector('.bootcraft-devices select') as HTMLSelectElement, 'phone');

    expect(field<HTMLSelectElement>('size', 'select').value).toBe('base');
  });
});

describe('the global colours and fonts', () => {
  it('are changed for the whole website, and pages keep only their ids', async () => {
    const { editor, styles } = await open(heading({ textColor: { base: 'global:brand' } }));
    button('Colours and fonts').click();
    const dialog = container.querySelector('dialog') as HTMLDialogElement;
    const inside = (text: string) =>
      [...dialog.querySelectorAll('button')].find((item) => item.textContent === text) as HTMLButtonElement;

    type(dialog.querySelector('.bootcraft-color input[type="text"]') as HTMLInputElement, '#aa0000');
    inside('Duplicate').click();
    inside('Save').click();
    await vi.waitFor(() => expect(container.querySelector('dialog')).toBeNull());

    const [sent] = saveDesign.mock.calls[0] as [Design];
    expect(sent.colors[0]).toEqual({ ...BRAND, value: '#aa0000' });
    expect(sent.colors[1]).toMatchObject({ title: 'Brand', value: '#aa0000' });
    expect(sent.colors[1]?.id).toMatch(/^[a-z0-9-]{1,40}$/);
    expect(sent.colors[1]?.id).not.toBe('brand');
    expect(css('design')).toBe(':root{--new:1;}');
    expect(styles()).toEqual({ textColor: { base: 'global:brand' } });
    expect(editor.getPage().root).toHaveLength(1);
  });

  it('keep the dialog open if they could not be saved', async () => {
    answer = () => ({ ok: false, message: 'Not possible.', problems: [{ path: '/colors/0', message: 'Bad' }] });
    await open(heading());
    button('Colours and fonts').click();
    [...container.querySelectorAll<HTMLElement>('dialog button')].find((item) => item.textContent === 'Save')?.click();

    await vi.waitFor(() => expect(container.querySelector('dialog [role="alert"]')?.textContent).toContain('Bad'));
    expect(css('design')).toContain('#0b6b61');
  });
});
