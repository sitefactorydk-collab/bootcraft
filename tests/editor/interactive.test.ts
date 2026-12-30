/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import grapesjs from 'grapesjs';
import { beforeEach, describe, expect, it } from 'vitest';
import { countedTo } from '../../packages/elements/assets/counter';
import { LABEL, OPEN } from '../../packages/editor/src/canvas-element';
import type { PageEditor } from '../../packages/editor/src/index';
import { createEditor } from '../../packages/editor/src/index';
import type { PageNode } from '../../packages/editor/src/page';
import { createForUser, createNode } from '../../packages/editor/src/page';
import { elements, normalised, php, previewHtml, translate } from './helpers';

let container: HTMLElement;
let editor: PageEditor;

const node = (id: string, type: string, props = {}, children: PageNode[] = []): PageNode => ({
  ...createNode(type, elements, props, children),
  id,
});
const text = (id: string) => node(id, 'text', { content: `<p>${id}</p>` });
const canvas = () => grapesjs.editors.at(-1) as (typeof grapesjs.editors)[number];
const root = () => canvas().getWrapper()?.getEl() as HTMLElement;
const all = (selector: string) => [...root().querySelectorAll<HTMLElement>(selector)];
const label = (id: string) => root().querySelector(`[${LABEL}="${id}"]`) as HTMLElement;
const click = (element: Element) => element.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
const heading = () => container.querySelector('.sfpb-panel h2')?.textContent;
const button = (name: string) =>
  [...container.querySelectorAll<HTMLElement>('button')].find((one) => one.textContent === name) as HTMLElement;
const shownPanels = () => all('.tab-pane.active').map(({ id }) => id);

async function open(...children: PageNode[]): Promise<void> {
  editor = await createEditor(container, {
    page: { schemaVersion: 2, root: [node('s', 'section', {}, children)] },
    schema: elements.schema,
    host: {
      translate,
      save: async (page) => ({ ok: true, page }),
      canvasStyles: async () => ({ head: '', htmlAttributes: {}, bodyAttributes: {}, rootClass: '' }),
      close: () => {},
    },
  });
}

const isLikePublicPage = () =>
  expect(previewHtml(canvas())).toBe(normalised(php<string[]>('render', [JSON.stringify(editor.getPage())])[0] ?? ''));

beforeEach(() => {
  container = document.createElement('div');
  document.body.replaceChildren(container);
  localStorage.clear();
});

const tabs = () =>
  node('t', 'tabs', {}, [
    node('one', 'tab', { title: 'One' }, [text('first')]),
    node('two', 'tab', { title: 'Two' }, [text('second')]),
  ]);

describe('tabs in the preview', () => {
  it('begin with the first one, and a click on a tab selects and shows its panel', async () => {
    await open(tabs());
    const before = editor.getPage();
    expect(shownPanels()).toEqual(['sfpb-one-panel']);
    isLikePublicPage();

    click(label('two').querySelector('button') as Element);
    expect(heading()).toBe('Tab');
    expect(shownPanels()).toEqual(['sfpb-two-panel']);
    expect(all('.nav-link.active').map(({ textContent }) => textContent)).toEqual(['Two']);
    expect(all('.nav-link').map((one) => one.getAttribute('aria-selected'))).toEqual(['false', 'true']);
    // What the editor shows is not a change of the page.
    expect(editor.getPage()).toEqual(before);
    expect(container.querySelector('.sfpb-status')?.textContent).toBe('');
  });

  it('show what is selected inside, and keep the tab afterwards', async () => {
    await open(tabs(), text('other'));
    canvas().select(
      canvas()
        .getWrapper()
        ?.find('*')
        .find((one) => one.get('node')?.id === 'second'),
    );
    expect(shownPanels()).toEqual(['sfpb-two-panel']);
    canvas().select(
      canvas()
        .getWrapper()
        ?.find('*')
        .find((one) => one.get('node')?.id === 'other'),
    );
    expect(shownPanels()).toEqual(['sfpb-two-panel']);
  });

  it('follow every change of the title and the order', async () => {
    await open(tabs());
    click(label('two').querySelector('button') as Element);
    const input = [...container.querySelectorAll('label')].find((one) => one.textContent === 'Title')
      ?.control as HTMLInputElement;
    input.value = 'New name';
    input.dispatchEvent(new Event('input'));
    expect(label('two').textContent).toBe('New name');

    button('Move up').click();
    expect(all(`[${LABEL}]`).map((one) => one.textContent)).toEqual(['New name', 'One']);
    isLikePublicPage();

    button('Delete').click();
    expect(all(`[${LABEL}]`).map((one) => one.textContent)).toEqual(['One']);
    expect(shownPanels()).toEqual(['sfpb-one-panel']);
    isLikePublicPage();

    button('Undo').click();
    expect(all(`[${LABEL}]`)).toHaveLength(2);
    expect(shownPanels()).toHaveLength(1);
  });
});

describe('other hidden parts in the preview', () => {
  it('are open while something in them is selected', async () => {
    await open(
      node('a', 'accordion', {}, [node('item', 'accordion-item', {}, [text('inside')])]),
      node('m', 'modal', {}, [text('window')]),
    );
    const select = (id: string) =>
      canvas().select(
        canvas()
          .getWrapper()
          ?.find('*')
          .find((one) => one.get('node')?.id === id),
      );
    const open_ = () => all(`[${OPEN}]`).map((one) => one.className.split(' ')[0]);

    expect(open_()).toEqual([]);
    select('inside');
    expect(open_()).toContain('accordion-item');
    expect(open_()).not.toContain('sfpb-modal');
    select('window');
    expect(open_()).toContain('sfpb-modal');
    expect(open_()).not.toContain('accordion-item');
    isLikePublicPage();
  });

  it('count slides again when one is moved', async () => {
    await open(
      node(
        'c',
        'carousel',
        {},
        ['x', 'y', 'z'].map((id) => node(id, 'slide', { title: id })),
      ),
    );
    click(label('z'));
    expect(all('.carousel-item.active').map((one) => one.getAttribute('aria-label'))).toEqual(['z']);
    button('Move up').click();
    const numbers = all('[data-bs-slide-to]').map((one) => [
      one.getAttribute('aria-label'),
      one.getAttribute('data-bs-slide-to'),
    ]);
    expect(numbers).toEqual([
      ['x', '0'],
      ['z', '1'],
      ['y', '2'],
    ]);
  });
});

describe('new elements', () => {
  it.each([
    ['accordion', 'accordion-item', ['Item 1', 'Item 2']],
    ['tabs', 'tab', ['Tab 1', 'Tab 2']],
    ['carousel', 'slide', ['Slide 1', 'Slide 2']],
  ])('%s comes with two parts', (type, part, titles) => {
    const { children } = createForUser(type, elements);
    expect(children.map((child) => child.type)).toEqual([part, part]);
    expect(children.map((child) => child.props.title)).toEqual(titles);
  });

  it('a part brings the element around it, or goes into the one that is selected', async () => {
    await open();
    container.querySelector<HTMLElement>('[data-type="tab"]')?.click();
    container.querySelector<HTMLElement>('[data-type="tab"]')?.click();
    const [first, ...others] = editor.getPage().root[0]?.children ?? [];
    expect(others).toEqual([]);
    expect(first?.type).toBe('tabs');
    expect(first?.children.map(({ type }) => type)).toEqual(['tab', 'tab']);
    expect(shownPanels()).toEqual([`sfpb-${first?.children[1]?.id}-panel`]);
  });
});

describe('a counter', () => {
  it.each([
    ['1,250+', 0, '0+'],
    ['1,250+', 0.4, '500+'],
    ['1,250+', 0.9, '1,125+'],
    ['1.250.000 €', 0.5, '625.000 €'],
    ['4.9 out of 5', 0.5, '2.4 out of 5'],
    ['0,75', 0.5, '0,37'],
    ['12 500', 0.1, '1 250'],
    ['24/7', 0.5, '12/7'],
    ['Since 1998', 1, 'Since 1998'],
    ['none', 0.5, 'none'],
  ])('%s at %d is %s', (whole, part, expected) => {
    expect(countedTo(whole, part)).toBe(expected);
  });
});
