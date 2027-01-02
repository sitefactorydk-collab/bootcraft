/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Locator } from '@playwright/test';
import type { Editor, Outline, StoredNode } from './joomla';
import { expect, outlineOf, test } from './joomla';

/** Layers, undo, copy and paste, writing on the page, shortcuts, and the question about unsaved changes. */
let title = '';

test.beforeEach(({ browserName }, { title: name }) => {
  title = `${name} (${browserName}, ${Date.now()})`;
});

const node = (id: string, type: string, props: object = {}, children: StoredNode[] = []) => ({
  id,
  type,
  version: 1,
  props: props as Record<string, unknown>,
  children,
});
const heading = (id: string, text: string) => node(id, 'heading', { text });
const content = (...root: StoredNode[]): string => JSON.stringify({ schemaVersion: 2, root });
/** The place in an element where nothing is yet. */
const empty = (editor: Editor, name: string): Locator =>
  editor.canvas.locator(`[data-bootcraft-slot="${name}: empty"]:empty`);
const outline = async (editor: Editor): Promise<Outline[]> => (await editor.save()).root.map(outlineOf);
const layer = (editor: Editor, name: string): Locator => editor.tree.getByRole('treeitem', { name, exact: true });
const showLayers = (editor: Editor): Promise<void> => editor.page.getByRole('tab', { name: 'Layers' }).click();

test('build, change and save a page with the keyboard alone', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  const { keyboard } = page;
  const tabTo = async (target: Locator): Promise<void> => {
    const way: string[] = [];

    for (let i = 0; i < 60; i++) {
      if (await target.evaluate((element) => element === document.activeElement)) {
        return;
      }

      await keyboard.press('Tab');
      way.push(await page.evaluate(() => document.activeElement?.outerHTML.slice(0, 120) ?? ''));
    }

    throw new Error(`Tab does not get there, but to:\n${way.join('\n')}`);
  };

  // From the top of the page, without ever using the mouse.
  await tabTo(page.getByRole('tab', { name: 'Elements' }));
  await keyboard.press('Tab');
  await expect(page.getByRole('button', { name: 'Saved sections and templates' })).toBeFocused();
  await keyboard.press('Tab');
  await expect(page.getByRole('searchbox', { name: 'Search' })).toBeFocused();
  await keyboard.type('subheading');
  await expect(editor.item('Text')).toBeVisible();
  await expect(editor.item('Row')).toBeHidden();
  await keyboard.press('Escape');
  await tabTo(editor.item('Row'));
  await keyboard.press('Enter');
  await expect(editor.message).toHaveText('Row added');

  // To the layers, and into the first column.
  await keyboard.press('F6');
  await keyboard.press('F6');
  await expect(page.getByRole('tab', { name: 'Elements' })).toBeFocused();
  await keyboard.press('ArrowRight');
  await tabTo(layer(editor, 'Row'));
  await keyboard.press('ArrowRight');
  await expect(layer(editor, 'Column').first()).toBeFocused();
  await keyboard.press('Shift+Tab');
  await keyboard.press('ArrowLeft');
  await tabTo(editor.item('Heading'));
  await keyboard.press('Space');
  await expect(editor.panel.getByLabel('Text', { exact: true })).toBeFocused();
  await keyboard.type('Hello');

  // Shortcuts work in the layers.
  await keyboard.press('F6');
  await keyboard.press('F6');
  await keyboard.press('ArrowRight');
  await tabTo(layer(editor, 'Heading: Hello'));
  await keyboard.press('ControlOrMeta+d');
  await expect(layer(editor, 'Heading: Hello')).toHaveCount(2);
  await keyboard.press('Enter');
  await keyboard.press('ControlOrMeta+a');
  await keyboard.type('Second');
  await keyboard.press('F6');
  await keyboard.press('F6');
  await tabTo(layer(editor, 'Heading: Second'));
  await keyboard.press('Alt+ArrowUp');
  await keyboard.press('ControlOrMeta+x');
  await expect(editor.canvas.getByRole('heading')).toHaveCount(1);
  await expect(layer(editor, 'Column').first()).toBeFocused();
  await keyboard.press('ArrowDown');
  await keyboard.press('ArrowDown');
  await keyboard.press('ControlOrMeta+v');
  await expect(editor.canvas.getByRole('heading')).toHaveText(['Hello', 'Second']);

  const answer = page.waitForResponse(
    (response) => response.request().postData()?.includes('page.saveContent') ?? false,
  );
  await keyboard.press('ControlOrMeta+s');
  await answer;
  await expect(editor.status).toHaveText('Saved');
  expect(await outline(editor)).toEqual([{ section: [{ row: [{ column: ['heading'] }, { column: ['heading'] }] }] }]);
});

test('write on the page and format the text there', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  const { keyboard } = page;
  const tool = (name: string): Locator => editor.panel.getByRole('button', { name, exact: true });
  await editor.load(
    content(
      node('s1', 'section', {}, [heading('h1', 'Old title'), node('t1', 'text', { content: '<p>First line</p>' })]),
    ),
  );
  const title1 = editor.canvas.getByRole('heading');
  const text = editor.canvas.locator('p');
  const stored = async () => (await editor.save()).root[0]?.children.map(({ props }) => props.text ?? props.content);

  await title1.dblclick({ position: { x: 20, y: 15 } });
  await keyboard.press('ControlOrMeta+a');
  await keyboard.type('Our café  <b>');
  await expect(editor.panel.getByLabel('Text', { exact: true })).toHaveValue('Our café  <b>');
  await keyboard.press('Enter');
  await expect(editor.canvas.locator('[contenteditable]')).toHaveCount(0);
  await expect(title1).toHaveText('Our café  <b>');

  // The buttons and the label are at the element again, and not where the old one was drawn.
  for (const part of ['.gjs-toolbar-item:visible', '.gjs-badge:visible']) {
    await expect(async () => {
      const [found, box] = [await page.locator(part).first().boundingBox({ timeout: 500 }), await title1.boundingBox()];
      expect(Math.abs((found?.y ?? 0) - (box?.y ?? 0))).toBeLessThan(80);
      expect(found?.x).toBeGreaterThan((box?.x ?? 0) - 5);
    }).toPass({ timeout: 5_000 });
  }

  await text.dblclick({ position: { x: 10, y: 10 } });
  await expect(editor.panel.getByText('You are writing on the page.')).toBeVisible();
  await keyboard.press('End');
  await keyboard.press('Enter');
  await keyboard.type('Second ');
  await tool('Bold').click();
  await keyboard.type('bold');
  await tool('Bold').click();
  await keyboard.press('Enter');
  await tool('Bulleted list').click();
  await keyboard.type('Cake');
  await keyboard.press('Shift+Home');
  await tool('Link').click();
  await editor.panel.getByLabel('Address', { exact: true }).fill('/cake');
  await tool('Apply').click();
  await expect(editor.canvas.getByRole('link', { name: 'Cake' })).toBeVisible();
  await keyboard.press('Escape');
  await expect(editor.canvas.locator('[contenteditable]')).toHaveCount(0);
  await expect(editor.text.getByRole('link', { name: 'Cake' })).toBeVisible();

  expect(await stored()).toEqual([
    'Our café  <b>',
    expect.stringMatching(
      /^<p>First line<\/p><p>Second[ \u00a0]<(b|strong)>bold<\/\1><\/p><ul><li><a href="\/cake">Cake<\/a><\/li><\/ul>$/,
    ),
  ]);

  // Also in a link. GrapesJS would take the space key there, and move the preview.
  await editor.canvas.getByRole('heading').click();
  const place = await editor.wrapper.boundingBox();
  await editor.item('Button').focus();
  await keyboard.press('Space');
  await keyboard.type('Go');
  await editor.canvas.getByText('Go').dblclick();
  await keyboard.press('ControlOrMeta+a');
  await keyboard.type('Go to the shop');
  await keyboard.press('Escape');
  await page.getByRole('tab', { name: 'Elements' }).press('Space');
  await expect(editor.canvas.locator('.btn')).toHaveText('Go to the shop');
  expect(await editor.wrapper.boundingBox()).toEqual(place);
  await page.getByRole('button', { name: 'Undo' }).focus();
  await expect(editor.panel.getByLabel('Label')).toHaveValue('Go to the shop');
  await editor.panel.getByRole('button', { name: 'Delete' }).press('Enter');

  // The mouse can select text, and a click elsewhere ends the writing.
  await text.first().dblclick({ position: { x: 10, y: 10 } });
  await title1.click();
  await expect(editor.canvas.locator('[contenteditable]')).toHaveCount(0);
  await expect(editor.panel.getByRole('heading', { name: 'Heading', level: 2 })).toBeVisible();

  // Undo while writing: the cursor stays in the text.
  await keyboard.press('F2');
  await keyboard.type('!');
  await expect(title1).toHaveText('Our café  <b>!');
  await keyboard.press('ControlOrMeta+z');
  await expect(title1).toHaveText('Our café  <b>');
  await keyboard.type('?');
  await expect(title1).toHaveText('Our café  <b>?');
});

test('build a page with the mouse, starting with any element', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.drag(editor.item('Heading'), editor.wrapper);
  await expect(editor.panel.getByRole('heading', { name: 'Heading', level: 2 })).toBeVisible();
  await editor.canvas.getByText('Heading: nothing to show yet').dblclick();
  await expect(editor.panel.getByLabel('Text', { exact: true })).toBeFocused();
  await page.keyboard.type('Welcome');
  await editor.drag(editor.item('Row'), editor.canvas.getByRole('heading'), { x: 0.5, y: 0.9 });
  await editor.drag(editor.item('Button'), empty(editor, 'Column').first());
  expect(await outline(editor)).toEqual([{ section: ['heading', { row: [{ column: ['button'] }, 'column'] }] }]);

  await test.step('empty space gives a new section', async () => {
    await editor.drag(editor.item('Text'), editor.wrapper, { x: 0.5, y: 0.8 });
    await expect(editor.panel.getByRole('heading', { name: 'Text', level: 2 })).toBeVisible();
    expect((await outline(editor)).at(-1)).toEqual({ section: ['text'] });
    await page.getByRole('button', { name: 'Undo' }).click();
    await expect(editor.canvas.getByText('Text: nothing to show yet')).toHaveCount(0);
  });

  await test.step('a column cannot stand alone', async () => {
    await editor.canvas.getByRole('heading').click();
    await editor.drag(editor.item('Column'), editor.canvas.getByRole('heading'));
    await expect(editor.message).toHaveText('Column was not added. Let go where a line shows its new place.');
    await expect(editor.panel.getByRole('heading', { name: 'Heading', level: 2 })).toBeVisible();
  });

  await test.step('undo and redo with the buttons', async () => {
    const undo = page.getByRole('button', { name: 'Undo' });
    await undo.click();
    await expect(empty(editor, 'Column')).toHaveCount(2);
    await undo.click();
    await expect(empty(editor, 'Column')).toHaveCount(0);
    await page.getByRole('button', { name: 'Redo' }).click();
    await expect(empty(editor, 'Column')).toHaveCount(2);
  });

  await test.step('move in the layers', async () => {
    await showLayers(editor);
    await editor.drag(
      layer(editor, 'Heading: Welcome').locator('.bootcraft-layer'),
      layer(editor, 'Column').last().locator('.bootcraft-layer'),
    );
    expect(await outline(editor)).toEqual([{ section: [{ row: ['column', { column: ['heading'] }] }] }]);
    // A row cannot go into itself.
    await editor.drag(
      layer(editor, 'Row').locator('.bootcraft-layer').first(),
      layer(editor, 'Column').last().locator('.bootcraft-layer').first(),
    );
    expect(await outline(editor)).toEqual([{ section: [{ row: ['column', { column: ['heading'] }] }] }]);
  });

  await test.step('the buttons on the element', async () => {
    await editor.canvas.getByRole('heading').click();
    const tools = page.locator('.gjs-toolbar-item');
    await tools.nth(2).click();
    await expect(editor.canvas.getByRole('heading')).toHaveCount(2);
    await tools.nth(1).click();
    await expect(editor.panel.getByRole('heading', { name: 'Column', level: 2 })).toBeVisible();
  });
});

test('shortcuts work once, also in the preview', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.load(content(node('s1', 'section', {}, [heading('h1', 'A'), heading('h2', 'B')])));
  await showLayers(editor);
  const headings = editor.canvas.getByRole('heading');
  const names = editor.tree.locator('.bootcraft-layer-name');
  const both = async (...texts: string[]): Promise<void> => {
    await expect(headings).toHaveText(texts);
    await expect(names).toHaveText(['Section', ...texts.map((text) => `Heading: ${text}`)]);
  };

  await headings.first().click();

  for (const [keys, ...texts] of [
    ['ControlOrMeta+d', 'A', 'A', 'B'],
    ['ControlOrMeta+z', 'A', 'B'],
    ['ControlOrMeta+Shift+z', 'A', 'A', 'B'],
    ['Delete', 'A', 'B'],
    ['ControlOrMeta+z', 'A', 'A', 'B'],
    ['ControlOrMeta+z', 'A', 'B'],
  ] as const) {
    await page.keyboard.press(keys);
    await both(...texts);
  }

  // GrapesJS would use these letters to select other elements.
  await headings.first().click();

  for (const letter of 'swad') {
    await page.keyboard.press(letter);
  }

  await expect(editor.panel.getByLabel('Text', { exact: true })).toHaveValue('A');
  await page.keyboard.press('Alt+ArrowDown');
  await both('B', 'A');
  await page.keyboard.press('ControlOrMeta+x');
  await both('B');
  await page.keyboard.press('ControlOrMeta+v');
  await both('B', 'A');
});

test('the editor waits for the style sheets of the preview', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await page.route('**/*.css*', async (route) => {
    if (route.request().frame() !== page.mainFrame()) {
      await new Promise((resolve) => setTimeout(resolve, 1_000));
    }

    await route.continue();
  });
  await editor.load(content(node('s1', 'section', {}, [heading('h1', 'A'), heading('h2', 'B')])));
  const place = () => editor.canvas.getByRole('heading').first().boundingBox();
  const before = await place();
  // The first click counts, although it comes at once.
  await editor.canvas.getByRole('heading').first().click();
  await expect(editor.panel.getByLabel('Text', { exact: true })).toHaveValue('A', { timeout: 1_000 });
  await page.waitForTimeout(1_500);
  expect(await place()).toEqual(before);
});

test('copy to another page', async ({ administration, page }) => {
  let editor = await administration.createPage(title);
  await editor.load(content(node('s1', 'section', {}, [heading('h1', 'Copy me')])));
  await editor.canvas.getByRole('heading').click();
  await page.keyboard.press('Escape');
  await expect(editor.panel.getByRole('heading', { name: 'Section', level: 2 })).toBeVisible();
  await page.keyboard.press('ControlOrMeta+c');
  await expect(editor.message).toHaveText('Section copied');
  await editor.close();

  editor = await administration.createPage(`${title} 2`);
  await editor.panel.getByRole('button', { name: 'Paste' }).click();
  const saved = await editor.save();
  expect(saved.root.map(outlineOf)).toEqual([{ section: ['heading'] }]);
  expect(saved.root[0]?.children[0]?.props.text).toBe('Copy me');
  expect(saved.root[0]?.id).not.toBe('s1');
});

test('closing asks before changes are lost', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  const dialog = page.getByRole('dialog', { name: 'Save your changes?' });
  const close = page.getByRole('button', { name: 'Close', exact: true });
  await editor.item('Section').click();

  await test.step('stay', async () => {
    await close.click();
    await expect(dialog.getByRole('button', { name: 'Save' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(close).toBeFocused();
    await expect(editor.wrapper).toBeVisible();
  });

  await test.step('the browser asks if the tab is closed or loaded again', async () => {
    const questions: string[] = [];
    page.once('dialog', (question) => {
      questions.push(question.type());
      void question.dismiss();
    });
    await page.evaluate(() => location.reload());
    await expect.poll(() => questions).toEqual(['beforeunload']);
    await expect(empty(editor, 'Section')).toBeVisible();
  });

  await test.step('save and close', async () => {
    await close.click();
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('heading', { name: 'Bootcraft: Pages' })).toBeVisible();
  });

  await test.step('discard', async () => {
    const again = await administration.openPage(title);
    await empty(again, 'Section').click();
    await page.keyboard.press('Delete');
    await expect(page.getByText('This page is empty.')).toBeVisible();
    await close.click();
    await dialog.getByRole('button', { name: 'Discard changes' }).click();
    await expect(page.getByRole('heading', { name: 'Bootcraft: Pages' })).toBeVisible();
    const last = await administration.openPage(title);
    await expect(empty(last, 'Section')).toBeVisible();
    // Nothing has changed, so it does not ask.
    await last.close();
  });
});

test('the list of shortcuts', async ({ administration, page }) => {
  await administration.createPage(title);
  await page.keyboard.press('ControlOrMeta+/');
  const dialog = page.getByRole('dialog', { name: 'Keyboard shortcuts' });
  await expect(dialog.getByText('Duplicate')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
});
