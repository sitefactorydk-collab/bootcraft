/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Component } from 'grapesjs';
import { describe, expect, it } from 'vitest';
import { childrenOf, contentOf, toComponent, toPage } from '../../packages/editor/src/adapter';
import { isAllowed } from '../../packages/editor/src/canvas-element';
import type { Page, PageNode } from '../../packages/editor/src/page';
import { createForUser, createNode } from '../../packages/editor/src/page';
import { Elements } from '../../packages/editor/src/schema';
import { elements, openCanvas, php, previewHtml, samplePages } from './helpers';

const missing: PageNode = {
  id: 'q1',
  type: 'vendor/faq',
  version: 4,
  props: { items: ['One', { deep: true }], open: true },
  children: [{ id: 'q2', type: 'vendor/answer', version: 1, props: {}, children: [] }],
};

const text = (content: string) => createNode('text', elements, { content });

async function open(page: Page) {
  const editor = await openCanvas(page);
  const wrapper = editor.getWrapper() as Component;

  return { editor, wrapper, read: () => toPage(wrapper, 1) };
}

describe('between GrapesJS and our page format', () => {
  it.each(samplePages())('nothing is lost: $name', async ({ page }) => {
    const { read } = await open(page);

    // The same text, not only the same data, so even the order of keys stays.
    expect(JSON.stringify(read())).toBe(JSON.stringify(page));
  });

  it('new elements are accepted by the server without changes', () => {
    const root = [
      createNode('section', elements, {}, [createForUser('row', elements), createForUser('text', elements)]),
    ];
    const json = JSON.stringify({ schemaVersion: 1, root });

    expect(php<string[]>('save', [json])).toEqual([json]);
  });

  it('elements of a missing add-on stay exactly as they are', async () => {
    const newer = { ...createNode('heading', elements, { text: 'Later', extra: 1 }), version: 99 };
    const page = { schemaVersion: 1, root: [createNode('section', elements, {}, [missing, newer, text('<p>A</p>')])] };
    const { editor, wrapper, read } = await open(page);
    const [section] = childrenOf(wrapper) as [Component];
    const [first] = childrenOf(section) as [Component];

    expect(read()).toEqual(page);
    expect(previewHtml(editor)).toContain('<p>A</p>');
    expect(previewHtml(editor)).not.toContain('Later');

    section.components().remove(first, { temporary: true } as never);
    section.components().add(first, { at: 2 });

    expect(read().root[0]?.children.map(({ id }) => id)).toEqual([newer.id, expect.any(String), 'q1']);
    expect(read().root[0]?.children[2]).toEqual(missing);
  });

  it('so do elements that the server cannot use as they were saved', () => {
    const steps = { ...createNode('example/steps', elements), props: { old: true } };
    const known = new Elements(elements.schema, new Set([steps.id]));

    expect(toComponent(steps, known)).toMatchObject({ node: { unavailable: steps }, components: [] });
    expect(toComponent(steps, elements)).toMatchObject({ node: { unavailable: null } });
  });

  it('moving and removing elements keeps the preview in order', async () => {
    const texts = ['A', 'B', 'C', 'D'].map((letter) => text(`<p>${letter}</p>`));
    const { editor, wrapper } = await open({ schemaVersion: 1, root: [createNode('section', elements, {}, texts)] });
    const [section] = childrenOf(wrapper) as [Component];
    const children = section.components();
    const shown = () => previewHtml(editor).replace(/<[^>]+>/g, '');

    expect(shown()).toBe('A\nB\nC\nD');

    const first = children.at(0);
    children.remove(first, { temporary: true } as never);
    children.add(first, { at: 2 });
    expect(shown()).toBe('B\nC\nA\nD');

    children.at(3).remove();
    expect(shown()).toBe('B\nC\nA');
    expect(toPage(wrapper, 1).root[0]?.children.map(({ props }) => props.content)).toEqual([
      '<p>B</p>',
      '<p>C</p>',
      '<p>A</p>',
    ]);
  });

  it('GrapesJS has no shortcuts and no undo of its own', async () => {
    const [sample] = samplePages();
    const editor = await openCanvas(sample?.page as Page);
    editor.getWrapper()?.components().at(0).remove();
    expect(editor.Keymaps.getAll()).toEqual({});
    expect(editor.UndoManager.hasUndo()).toBe(false);
  });

  it('elements only go where the page format allows them', async () => {
    const row = createForUser('row', elements);
    const section = createNode('section', elements, {}, [row, text('<p>A</p>'), missing]);
    const { wrapper } = await open({ schemaVersion: 1, root: [section] });
    const [sectionPart] = childrenOf(wrapper) as [Component];
    const [rowPart, textPart, missingPart] = childrenOf(sectionPart) as [Component, Component, Component];
    const [columnPart] = childrenOf(rowPart) as [Component];

    expect(contentOf(columnPart).type).toBe('column');
    expect(isAllowed(sectionPart, wrapper, elements)).toBe(true);
    // The editor puts a section around it. A column needs a row, and must not leave it by accident.
    expect(isAllowed(textPart, wrapper, elements)).toBe(true);
    expect(isAllowed(columnPart, wrapper, elements)).toBe(false);
    expect(isAllowed(textPart, rowPart, elements)).toBe(false);
    expect(isAllowed(textPart, columnPart, elements)).toBe(true);
    expect(isAllowed(rowPart, columnPart, elements)).toBe(true);
    expect(isAllowed(columnPart, sectionPart, elements)).toBe(false);
    expect(isAllowed(sectionPart, sectionPart, elements)).toBe(false);
    expect(isAllowed(textPart, missingPart, elements)).toBe(false);
    expect(isAllowed(missingPart, sectionPart, elements)).toBe(true);
    expect(isAllowed(missingPart, columnPart, elements)).toBe(false);
  });
});
