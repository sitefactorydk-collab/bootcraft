/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import grapesjs from 'grapesjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { FieldValue, Host } from '../../packages/editor/src/index';
import { createEditor } from '../../packages/editor/src/index';
import type { Page } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import { RAW } from '../../packages/editor/src/raw-html';
import { Elements } from '../../packages/editor/src/schema';
import { TemplateRenderer } from '../../packages/editor/src/template';
import { elements, translate } from './helpers';

const attack = '<img src="x" onerror="x()"><script>x()</script>';
const fields: FieldValue[] = [
  { name: 'price', title: 'Price', html: '5 €', labelled: 'Price: 5 €' },
  { name: 'code', title: 'Code', html: attack, labelled: attack },
];
const save = vi.fn(async (page: Page) => ({ ok: true as const, page, revision: '' }));

async function open(name: string, own?: FieldValue[]) {
  const container = document.createElement('div');
  document.body.replaceChildren(container);
  const host: Host = {
    translate,
    save,
    canvasStyles: async () => ({ head: '', htmlAttributes: {}, bodyAttributes: {}, rootClass: '' }),
    close: () => undefined,
    ...(own === undefined ? {} : { fields: own }),
  };
  const page: Page = {
    schemaVersion: 2,
    root: [createNode('section', elements, {}, [createNode('field', elements, { field: name })])],
  };
  const editor = await createEditor(container, { page, schema: elements.schema, host });

  return { container, editor };
}

const isOffered = (container: HTMLElement) => container.querySelector('[data-type="field"]') !== null;

/** Selects the element, which opens its settings. */
function choose(container: HTMLElement): HTMLSelectElement | null {
  const canvas = grapesjs.editors.at(-1);
  canvas?.select(canvas.getWrapper()?.components().at(0).components().at(0));

  return container.querySelector('[data-setting="field"] select');
}

describe('custom fields', () => {
  afterEach(() => vi.clearAllMocks());

  it('are only offered where there can be some', async () => {
    expect(isOffered((await open('', fields)).container)).toBe(true);
    expect(isOffered((await open('', [])).container)).toBe(true);
    expect(isOffered((await open('')).container)).toBe(false);
  });

  it('can be chosen from a list', async () => {
    const { container, editor } = await open('price', fields);
    const select = choose(container) as HTMLSelectElement;

    expect([...select.options].map(({ text }) => text)).toEqual(['Choose a field', 'Price', 'Code']);
    expect(select.value).toBe('price');
    select.value = 'code';
    select.dispatchEvent(new Event('change'));
    expect(editor.getPage().root[0]?.children[0]?.props).toEqual({ field: 'code', showLabel: true });
  });

  it('stay chosen after they are deleted', async () => {
    const { container, editor } = await open('gone', fields);
    const select = choose(container) as HTMLSelectElement;

    expect(select.selectedOptions[0]?.text).toBe('gone (not available)');
    expect(editor.getPage().root[0]?.children[0]?.props.field).toBe('gone');
  });

  it('say why there is nothing to choose', async () => {
    const inArticle = await open('', []);
    choose(inArticle.container);
    expect(inArticle.container.textContent).toContain('There are no custom fields for this article yet.');

    const onPage = await open('');
    choose(onPage.container);
    expect(onPage.container.textContent).toContain('Custom fields can only be shown in articles.');
  });

  it('are shown in a frame, where scripts do not run', () => {
    const definition = elements.get('field');
    const known = new Elements(elements.schema, undefined, false, fields);
    const templates = new TemplateRenderer(known.schema, undefined, undefined, known.fields);
    const render = (props: object) => templates.render(document, definition as never, { ...props }, 'f1')?.element;
    const element = render({ field: 'code', showLabel: false });
    const frame = element?.firstElementChild;

    expect(element?.outerHTML).toMatch(/^<div class="bootcraft-custom-field"><iframe /);
    expect(frame?.getAttribute('sandbox')).toBe('allow-same-origin');
    expect(frame?.getAttribute('title')).toBe('Code');
    expect(render({ field: 'price', showLabel: true })?.firstElementChild?.getAttribute(RAW)).toBe('Price: 5 €');
    expect(render({ field: 'price', showLabel: false })?.firstElementChild?.getAttribute(RAW)).toBe('5 €');
    expect(render({ field: 'gone', showLabel: false })).toBeUndefined();
    expect(render({ field: '', showLabel: false })).toBeUndefined();
  });
});
