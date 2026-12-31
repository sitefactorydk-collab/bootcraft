/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Conflict, Host, Library, SaveResult, StoredPage, Versions } from '../../packages/editor/src/index';
import { createEditor } from '../../packages/editor/src/index';
import type { Page, PageNode } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import { Elements } from '../../packages/editor/src/schema';
import { elements, php, translate } from './helpers';

let container: HTMLElement;
let answers: SaveResult[];
const save = vi.fn(
  async (page: Page, revision: string): Promise<SaveResult> =>
    answers.shift() ?? { ok: true, page, revision: `${revision}+` },
);

const heading = (text: string) => createNode('heading', elements, { text });
const section = (...children: PageNode[]) => createNode('section', elements, {}, children);
const pageOf = (...root: PageNode[]): Page => ({ schemaVersion: 2, root });
const stored = (...root: PageNode[]): StoredPage => ({ page: pageOf(...root), unavailable: [], html: '', css: '' });
const textsOf = (page: Page) => page.root.map(({ children }) => children.map(({ props }) => props.text));
const wait = () => new Promise((resolve) => setTimeout(resolve, 20));

const button = (text: string) =>
  [...container.querySelectorAll('button')].filter((item) => item.textContent === text).at(-1) as HTMLButtonElement;
const dialog = () => container.querySelector('dialog') as HTMLDialogElement;
const message = () => container.querySelector('.bootcraft-message')?.textContent;

async function press(text: string): Promise<void> {
  button(text).click();
  await wait();
}

/** jsdom does not load what is in srcdoc, so this says that it is ready. */
async function previewIsReady(): Promise<void> {
  container.querySelector('dialog iframe')?.dispatchEvent(new Event('load'));
  await wait();
}

function open(root: PageNode[], more: Partial<Host> = {}, options: { mayUseHtml?: boolean } = {}) {
  const host: Host = {
    translate,
    save,
    canvasStyles: async () => ({ head: '', htmlAttributes: {}, bodyAttributes: {}, rootClass: 'site' }),
    close: vi.fn(),
    ...more,
  };

  return createEditor(container, {
    page: pageOf(...root),
    schema: elements.schema,
    host,
    revision: 'first',
    mayUseHtml: true,
    ...options,
  });
}

beforeEach(() => {
  container = document.createElement('div');
  document.body.replaceChildren(container);
  answers = [];
  save.mockClear();
  localStorage.clear();
});

describe('saving when somebody else works on the page', () => {
  const theirs = section(heading('Theirs'));
  const conflict: Conflict = {
    by: 'Anna',
    date: '2026-12-31T10:00:00+00:00',
    isOpen: false,
    revision: 'theirs',
    stored: stored(theirs),
  };
  const refused = (more: Partial<Conflict> = {}): SaveResult => ({
    ok: false,
    message: '',
    problems: [],
    conflict: { ...conflict, ...more },
  });

  it('says what it has seen, and remembers what it gets', async () => {
    const editor = await open([section(heading('Mine'))]);
    await editor.save();
    await editor.save();

    expect(save.mock.calls.map(([, revision]) => revision)).toEqual(['first', 'first+']);
  });

  it('tells who it was, and keeps everything if the user goes on', async () => {
    const editor = await open([section(heading('Mine'))]);
    answers = [refused()];
    void editor.save();
    await wait();

    expect(dialog().textContent).toContain('Anna saved this page on');
    await press('Keep editing');
    expect(textsOf(editor.getPage())).toEqual([['Mine']]);
    expect(container.querySelector('.bootcraft-status')?.textContent).toBe('Not saved');

    // Nothing was decided, so the next time it is the same.
    void editor.save();
    await wait();
    expect(save.mock.calls.at(-1)?.[1]).toBe('first');
  });

  it('shows the other version, and undo brings the own one back', async () => {
    const editor = await open([section(heading('Mine'))]);
    answers = [refused()];
    void editor.save();
    await wait();
    await press('Show the other version');

    expect(textsOf(editor.getPage())).toEqual([['Theirs']]);
    await press('Undo');
    expect(textsOf(editor.getPage())).toEqual([['Mine']]);
    await editor.save();
    expect(save.mock.calls.at(-1)?.[1]).toBe('theirs');
  });

  it('replaces it only if the user says so', async () => {
    const editor = await open([section(heading('Mine'))]);
    answers = [refused()];
    void editor.save();
    await wait();
    expect(save).toHaveBeenCalledTimes(1);
    await press('Replace it with mine');

    expect(save).toHaveBeenCalledTimes(2);
    expect(save.mock.calls[1]?.[1]).toBe('theirs');
    expect(textsOf(save.mock.calls[1]?.[0] as Page)).toEqual([['Mine']]);
    expect(container.querySelector('.bootcraft-status')?.textContent).toBe('Saved');
  });

  it('does not offer to replace what somebody is working on', async () => {
    const editor = await open([section(heading('Mine'))]);
    answers = [refused({ isOpen: true, by: '', revision: 'first' })];
    void editor.save();
    await wait();

    expect(dialog().textContent).toContain('Somebody has been working on this page since');
    expect([...dialog().querySelectorAll('button')].map((item) => item.textContent)).toEqual(['Keep editing']);
  });
});

describe('versions', () => {
  const old = section(heading('Old'), heading('Older'));
  const read = vi.fn(async () => stored(old));
  const list = vi.fn<Versions['list']>(async () => ({
    isOn: true,
    versions: [
      { id: '2', date: '2026-12-31T10:00:00+00:00', by: 'Anna', isCurrent: true },
      { id: '1', date: '2026-12-30T10:00:00+00:00', by: '', isCurrent: false },
    ],
  }));

  it('are restored as one step that is not saved yet', async () => {
    const editor = await open([section(heading('New'))], { versions: { list, read } });
    button('Versions').click();
    await previewIsReady();

    const entries = [...dialog().querySelectorAll('label')];
    expect(entries.map((entry) => entry.textContent)).toEqual([
      expect.stringMatching(/\(saved last\)Anna$/),
      expect.stringMatching(/Somebody$/),
    ]);
    entries[1]?.click();
    await wait();
    expect(read).toHaveBeenLastCalledWith('1');
    await press('Restore this version');

    expect(dialog()).toBeNull();
    expect(textsOf(editor.getPage())).toEqual([['Old', 'Older']]);
    expect(save).not.toHaveBeenCalled();
    expect(container.querySelector('.bootcraft-status')?.textContent).toBe('Changes not saved');
    await press('Undo');
    expect(textsOf(editor.getPage())).toEqual([['New']]);
  });

  it('keep elements that are not available as they were', async () => {
    const missing = { id: 'x1', type: 'shop/list', version: 3, props: { a: 1 }, children: [] };
    const before = { ...missing, props: { a: 2 } };
    const editor = await open([section(missing)], {
      versions: { list, read: async () => ({ ...stored(section(before)), unavailable: ['x1'] }) },
    });
    button('Versions').click();
    await previewIsReady();
    await press('Restore this version');

    expect(editor.getPage().root[0]?.children).toEqual([before]);
    await press('Undo');
    expect(editor.getPage().root[0]?.children).toEqual([missing]);
  });

  it('say why there is nothing to see', async () => {
    await open([], { versions: { list: () => Promise.reject(new Error('No connection')), read } });
    button('Versions').click();
    await wait();

    expect(dialog().querySelector('[role="alert"]')?.textContent).toBe('No connection');
    await press('Restore this version');
    expect(dialog()).not.toBeNull();
  });
});

describe('the library', () => {
  const add = vi.fn<NonNullable<Library['addSection']>>(async () => {});
  const remove = vi.fn(async () => {});
  const saved = { id: '7', title: 'Our offer', date: '2026-12-31T10:00:00+00:00', by: 'Anna', mayDelete: true };
  const library = (sections = [saved], content = stored(section(heading('Offer')))): Library => ({
    list: async () => ({ sections, templates: [{ id: 'home', title: 'Home page', description: 'To begin with' }] }),
    readSection: async () => content,
    readTemplate: async () => stored(section(heading('One')), section(heading('Two'))),
    addSection: add,
    removeSection: remove,
  });

  beforeEach(() => {
    add.mockClear();
    remove.mockClear();
  });

  it('adds a copy with new ids after the selected section', async () => {
    const editor = await open([section(heading('A')), section(heading('B'))], { library: library() });
    button('Section: A')?.click();
    [...container.querySelectorAll<HTMLElement>('.bootcraft-content button')][0]?.click();

    for (let i = 0; i < 2; i++) {
      button('Saved sections and templates').click();
      await previewIsReady();
      await press('Add to page');
    }

    const page = editor.getPage();
    const ids = JSON.stringify(page).match(/"id":"[^"]+"/g) ?? [];
    expect(textsOf(page)).toEqual([['A'], ['Offer'], ['Offer'], ['B']]);
    expect(new Set(ids).size).toBe(ids.length);
    expect(message()).toBe('Our offer added to the page');
    expect(php('save', [JSON.stringify(page)])).toEqual([JSON.stringify(page)]);
  });

  it('offers templates on an empty page, as one step', async () => {
    const editor = await open([], { library: library() });
    button('Start with a template').click();
    await previewIsReady();
    expect(dialog().querySelector('label')?.textContent).toContain('Home page');
    await press('Add to page');

    expect(textsOf(editor.getPage())).toEqual([['One'], ['Two']]);
    expect(container.querySelector<HTMLElement>('.bootcraft-empty')?.hidden).toBe(true);
    await press('Undo');
    expect(editor.getPage().root).toEqual([]);
  });

  it('does not add what the user may not use', async () => {
    const code = createNode('html', new Elements(elements.schema, undefined, true), { code: '<b>A</b>' });
    const editor = await open([], { library: library([saved], stored(section(code))) }, { mayUseHtml: false });
    button('Saved sections and templates').click();
    await previewIsReady();
    expect(dialog().querySelector('[role="alert"]')?.textContent).toContain('cannot be added here');
    await press('Add to page');

    expect(dialog()).not.toBeNull();
    expect(editor.getPage().root).toEqual([]);
  });

  it('saves the selected section with a name', async () => {
    const editor = await open([section(heading('Prices'))], { library: library() });
    [...container.querySelectorAll<HTMLElement>('.bootcraft-content button')][0]?.click();
    button('Save to library').click();
    const name = dialog().querySelector('input') as HTMLInputElement;
    expect(name.value).toBe('Prices');

    add.mockRejectedValueOnce(new Error('Enter a name'));
    await press('Save');
    expect(dialog().querySelector('[role="alert"]')?.textContent).toBe('Enter a name');
    name.value = 'Price list';
    await press('Save');

    expect(add).toHaveBeenLastCalledWith('Price list', editor.getPage());
    expect(message()).toBe('Price list saved to the library');
    [...container.querySelectorAll<HTMLElement>('.bootcraft-content button')][0]?.click();
    expect(button('Save to library')).toBeUndefined();
  });

  it('asks again before it deletes something', async () => {
    await open([], { library: library([saved, { ...saved, id: '8', title: 'Of others', mayDelete: false }]) });
    button('Saved sections and templates').click();
    await previewIsReady();
    await press('Delete from the library');
    expect(remove).not.toHaveBeenCalled();
    await press('Press again to delete it for good');

    expect(remove).toHaveBeenCalledWith('7');
    expect(dialog().querySelector('label')?.textContent).toContain('Of others');
    expect(button('Delete from the library').hidden).toBe(true);
  });
});
