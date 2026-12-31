/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import grapesjs from 'grapesjs';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createEditor } from '../../packages/editor/src/index';
import type { Page, PageNode } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import { RAW, rawFrame } from '../../packages/editor/src/raw-html';
import { elements, translate } from './helpers';

const context = { head: '<link rel="stylesheet" href="/site.css">', nothing: 'Nothing', title: 'Preview' };
const frameOf = (code: string) => rawFrame(document, code, 'h1', context);
const read = (frame: HTMLIFrameElement) => new DOMParser().parseFromString(frame.srcdoc, 'text/html');

describe('the frame for raw HTML', () => {
  it('never runs scripts', () => {
    expect(frameOf('<script>a()</script>').getAttribute('sandbox')).toBe('allow-same-origin');
  });

  it('has its policy before everything else, and loads nothing from other websites', () => {
    const [first, second] = read(frameOf('<img src="https://example.com/a.png">')).head.children;
    const policy = first?.getAttribute('content') ?? '';

    expect(first?.getAttribute('http-equiv')).toBe('Content-Security-Policy');
    expect(second?.getAttribute('href')).toBe('/site.css');
    expect(policy).toContain("default-src 'none'");
    expect(policy).not.toContain('*');
    expect(policy).not.toContain('https:');
    expect(policy).not.toContain('script-src');
  });

  it.each([
    '<meta http-equiv="refresh" content="0;url=https://example.com">',
    '<base href="https://example.com/">',
    '<link rel="preconnect" href="https://example.com">',
    '<LINK REL="dns-prefetch" HREF="//example.com">',
    '<div><p><link rel=prefetch href="//example.com"></p></div>',
    '<iframe src="https://example.com/map"></iframe>',
    '<iframe srcdoc="<p>A</p><iframe src=&quot;https://example.com&quot;></iframe>"></iframe>',
  ])('leaves out what a policy does not cover: %s', (code) => {
    expect(frameOf(code).getAttribute(RAW)).not.toContain('example.com');
  });

  it('is empty until the policy applies, because browsers read ahead', () => {
    const frame = frameOf('</body></html></iframe>"><b>A</b></template><i>B</i>');

    expect(read(frame).body.innerHTML).toBe('');
    expect(frame.getAttribute(RAW)).toBe('"&gt;<b>A</b><i>B</i>');
  });
});

describe('raw HTML in the editor', () => {
  let container: HTMLElement;
  const save = vi.fn(async (page: Page) => ({ ok: true as const, page, revision: '' }));
  const raw = () => createNode('html', elements, { code: '<b onclick="x()">Code</b>', askFirst: false, title: 'Map' });
  const section = (...children: PageNode[]) => createNode('section', elements, {}, children);
  const get = <T extends HTMLElement>(selector: string) => container.querySelector(selector) as T;
  const press = (action: string) => get(`.bootcraft-panel [data-action="${action}"]`).click();
  const message = () => get('.bootcraft-message').textContent;

  async function open(mayUseHtml: boolean, page: PageNode, type = 'html') {
    const editor = await createEditor(container, {
      page: { schemaVersion: 2, root: [page] },
      schema: elements.schema,
      host: {
        translate,
        save,
        canvasStyles: async () => ({ head: '', htmlAttributes: {}, bodyAttributes: {}, rootClass: '' }),
        close: vi.fn(),
      },
      mayUseHtml,
    });
    const canvas = grapesjs.editors.at(-1) as (typeof grapesjs.editors)[number];
    const all = canvas.getWrapper()?.find('*') ?? [];
    canvas.select(all.find((item) => (item.get('node') as PageNode | null)?.type === type));

    return { editor, canvas };
  }

  beforeEach(() => {
    container = document.createElement('div');
    document.body.replaceChildren(container);
    localStorage.clear();
  });

  it('is only in the frame, never in the preview itself', async () => {
    const { canvas } = await open(true, section(raw()));
    const preview = canvas.Canvas.getDocument() as Document;

    expect(preview.querySelector(`iframe[${RAW}]`)).not.toBeNull();
    expect(preview.querySelector('[onclick]')).toBeNull();
    expect(preview.body.textContent).not.toContain('Code');
  });

  it('can be changed with the permission', async () => {
    const { editor } = await open(true, section(raw()));
    const code = get<HTMLTextAreaElement>('[data-setting="code"] textarea');
    expect(code.value).toBe('<b onclick="x()">Code</b>');
    code.value = '<i>New</i>';
    code.dispatchEvent(new Event('input'));

    expect(editor.getPage().root[0]?.children[0]?.props.code).toBe('<i>New</i>');
    press('duplicate');
    expect(editor.getPage().root[0]?.children).toHaveLength(2);
  });

  it('is not offered without the permission', async () => {
    await open(false, section());
    expect(get('[data-type="html"]')).toBeNull();
    expect(get('[data-type="text"]')).not.toBeNull();
  });

  it('can only be moved, styled and deleted without the permission', async () => {
    const { editor } = await open(false, section(raw(), createNode('heading', elements, { text: 'A' })));

    expect(get('.bootcraft-panel').textContent).toContain('You do not have the permission for raw HTML');
    expect(get<HTMLTextAreaElement>('[data-setting="code"] textarea').matches(':disabled')).toBe(true);
    expect(get<HTMLInputElement>('[data-setting="askFirst"] input').matches(':disabled')).toBe(true);
    expect(get<HTMLInputElement>('[data-setting="style-marginTop"] input').matches(':disabled')).toBe(false);

    for (const action of ['duplicate', 'copy']) {
      press(action);
      expect(message()).toBe(translate('cannotCopyHtml'));
    }

    press('moveDown');
    expect(editor.getPage().root[0]?.children.map(({ type }) => type)).toEqual(['heading', 'html']);
    press('delete');
    expect(editor.getPage().root[0]?.children.map(({ type }) => type)).toEqual(['heading']);
  });

  it('cannot be copied with the section around it either', async () => {
    const { editor } = await open(false, section(raw()), 'section');
    press('duplicate');

    expect(message()).toBe(translate('cannotCopyHtml'));
    expect(editor.getPage().root).toHaveLength(1);
  });

  it('cannot be pasted without the permission', async () => {
    localStorage.setItem('bootcraft-clipboard', JSON.stringify(section(raw())));
    const { editor } = await open(false, section(), 'section');
    press('paste');

    expect(message()).toBe(translate('cannotPaste'));
    expect(editor.getPage().root).toHaveLength(1);
  });
});
