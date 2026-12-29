/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { readFileSync } from 'node:fs';
import type { Locator } from '@playwright/test';
import type { StoredNode } from './joomla';
import { expect, outlineOf, test } from './joomla';

/** Every run needs its own names, because the site stays the same for all browsers. */
let title = '';

test.beforeEach(({ browserName }, { title: name }) => {
  title = `${name} (${browserName}, ${Date.now()})`;
});

test('create, edit, save, reopen and view through a menu item', async ({ administration, page }) => {
  let editor = await administration.createPage(title);

  await test.step('build a page by dragging', async () => {
    await expect(page.getByText('This page is empty.')).toBeVisible();
    await editor.drag(editor.item('Section'), editor.wrapper);
    await editor.drag(editor.item('Row'), editor.element('section'));
    await editor.drag(editor.item('Text'), editor.element('column', 0));
    await editor.text.click();
    await page.keyboard.type('We are open every day.');
    await editor.drag(editor.item('Button'), editor.element('column', 1));
    await editor.panel.getByLabel('Label').fill('Book a table');
    await editor.panel.getByLabel('Link', { exact: true }).fill('https://example.com/book?a=1&b=2');
  });

  await test.step('add a heading with the keyboard', async () => {
    await editor.panel.getByRole('button', { name: 'Section', exact: true }).click();
    await editor.item('Heading').focus();
    await page.keyboard.press('Enter');
    await expect(editor.panel.getByLabel('Text', { exact: true })).toBeFocused();
    await page.keyboard.type('Café <b>"Ø"</b>');
    await editor.panel.getByLabel('Level').selectOption({ label: 'Heading 1' });
    await editor.panel.getByRole('button', { name: 'Move up' }).press('Enter');
    await expect(editor.canvas.getByRole('heading', { level: 1, name: 'Café <b>"Ø"</b>' })).toBeVisible();
  });

  const saved = await editor.save();
  expect(saved.root.map(outlineOf)).toEqual([
    { section: ['heading', { row: [{ column: ['text'] }, { column: ['button'] }] }] },
  ]);

  await test.step('close and open it again', async () => {
    await editor.close();
    editor = await administration.openPage(title);
    await expect(editor.canvas.getByRole('heading', { level: 1, name: 'Café <b>"Ø"</b>' })).toBeVisible();
    expect(await editor.save()).toEqual(saved);
  });

  await test.step('change it', async () => {
    await editor.canvas.getByRole('link', { name: 'Book a table' }).click();
    await expect(editor.panel.getByRole('heading', { name: 'Button', level: 2 })).toBeVisible();
    await editor.panel.getByRole('radio', { name: 'Outline' }).check();
    await expect(editor.status).toHaveText('Changes not saved');
    await editor.save();
    await editor.close();
  });

  await test.step('view it as a visitor', async () => {
    const item = `Menu ${title}`;
    await administration.createMenuItem(item, title);

    const visitor = await page.context().browser()?.newContext({ locale: 'en-GB' });
    const site = await visitor?.newPage();

    if (site === undefined) {
      throw new Error('No browser');
    }

    await site.goto(new URL('/', page.url()).href);
    await site.getByRole('link', { name: item }).click();

    const content = site.locator('.com-sfpagebuilder-page');
    await expect(content.getByRole('heading', { level: 1, name: 'Café <b>"Ø"</b>' })).toBeVisible();
    await expect(content.getByText('We are open every day.')).toBeVisible();

    const button = content.getByRole('link', { name: 'Book a table' });
    await expect(button).toHaveAttribute('href', 'https://example.com/book?a=1&b=2');
    await expect(button).toHaveClass('btn btn-outline-primary');
    await visitor?.close();
  });
});

test('move elements on the page with the mouse', async ({ administration }) => {
  const editor = await administration.createPage(title);
  await editor.load(
    page(
      heading('h1', 'First'),
      heading('h2', 'Second'),
      element('r1', 'row', {}, [element('c1', 'column', {}, [heading('h3', 'Third')])]),
    ),
  );
  const moveHandle = editor.page.locator('.gjs-toolbar-item').first();
  const third = editor.canvas.getByRole('heading', { name: 'Third' });

  await editor.canvas.getByRole('heading', { name: 'First' }).click();
  await editor.drag(moveHandle, third, { x: 0.5, y: 0.9 });
  expect((await editor.save()).root.map(outlineOf)).toEqual([
    { section: ['heading', { row: [{ column: ['heading', 'heading'] }] }] },
  ]);

  // A row cannot go into a heading, nor a column out of its row.
  await editor.panel.getByRole('button', { name: 'Column', exact: true }).click();
  await editor.drag(moveHandle, editor.canvas.getByRole('heading', { name: 'Second' }));
  expect((await editor.save()).root.map(outlineOf)).toEqual([
    { section: ['heading', { row: [{ column: ['heading', 'heading'] }] }] },
  ]);
});

test('write and format text', async ({ administration, page: tab }) => {
  const editor = await administration.createPage(title);
  const { keyboard } = tab;
  const tool = (name: string): Locator => editor.panel.getByRole('button', { name, exact: true });
  const content = async (): Promise<unknown> => (await editor.save()).root[0]?.children[0]?.props.content;

  await editor.item('Text').click();
  await expect(editor.text).toBeFocused();

  await test.step('type, make bold, and add a list and a link', async () => {
    await keyboard.type('Open ');
    await tool('Bold').click();
    await keyboard.type('daily');
    await tool('Bold').click();
    await keyboard.press('Enter');
    await tool('Bulleted list').click();
    await keyboard.type('Coffee');
    await keyboard.press('Enter');
    await keyboard.type('Cake');
    await keyboard.press('Shift+Home');
    await tool('Link').click();
    await editor.panel.getByLabel('Address').fill('javascript:alert(1)');
    await tool('Apply').click();
    await expect(editor.panel.getByRole('alert')).toContainText('Use an address on this site');
    await editor.panel.getByLabel('Address').fill('/cake?a=1&b=2');
    await tool('Apply').click();

    // In front of a new format, Firefox leaves a space that does not break the line.
    expect(await content()).toMatch(
      /^<p>Open[ \u00a0]<(b|strong)>daily<\/\1><\/p><ul><li>Coffee<\/li><li><a href="\/cake\?a=1&amp;b=2">Cake<\/a><\/li><\/ul>$/,
    );
  });

  await test.step('paste from another program', async () => {
    await editor.text.press('ControlOrMeta+a');
    await keyboard.press('Delete');
    await editor.paste(`<meta charset="utf-8"><b style="font-weight:normal;" id="docs-internal-guid-1">
      <p dir="ltr" style="line-height:1.38"><span style="font-size:11pt;color:#f00" onclick="alert(1)">One</span></p>
      <p><strong>Two</strong><img src="x" onerror="alert(1)"><script>alert(1)</script></p></b>`);
    await keyboard.press('Enter');
    await editor.paste('<div>Three</div><div>Four</div>');

    const text = String(await content());
    expect(text).not.toMatch(/style|class|script|onerror|img|<b>|span|div/);
    // Firefox leaves the empty lines behind the text that is pasted into them.
    expect(text.replace(/\s*\n\s*|<p>(<br>)?<\/p>/g, '')).toBe(
      '<p>One</p><p><strong>Two</strong></p><p>Three</p><p>Four</p>',
    );
  });
});

test('the preview looks like the public page', async ({ administration, page: tab, baseURL }) => {
  const editor = await administration.createPage(title);
  await editor.load(readFileSync('tests/fixtures/pages/content.json', 'utf8'));
  const id = new URL(tab.url()).searchParams.get('id');
  const site = await tab.context().newPage();

  for (const [device, width] of [
    ['Desktop', 1280],
    ['Tablet', 768],
    ['Phone', 375],
  ] as const) {
    await tab.getByRole('button', { name: device, exact: true }).click();
    await site.setViewportSize({ width, height: 900 });
    await site.goto(`${baseURL}/index.php?option=com_sfpagebuilder&view=page&tmpl=component&id=${id}`);

    const visible = await looks(site.locator('.com-sfpagebuilder-page'));
    expect(visible.length).toBeGreaterThan(15);
    await expect(async () => {
      const shown = await looks(editor.wrapper);
      expect(shown.map(({ look }) => look)).toEqual(visible.map(({ look }) => look));
      // Browsers may round differently inside a frame that is made smaller to fit.
      const offsets = shown.flatMap(({ box }, i) => box.map((value, n) => Math.abs(value - (visible[i]?.box[n] ?? 0))));
      expect(Math.max(...offsets)).toBeLessThan(1);
    }).toPass({ timeout: 15_000 });
  }
});

test('nothing is lost when the user is logged out', async ({ administration, page: tab, context, trouble }) => {
  const editor = await administration.createPage(title);
  await editor.item('Heading').click();
  await tab.keyboard.type('Still here');
  await context.clearCookies();
  await tab.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(tab.getByRole('alert').first()).toContainText('Your changes are still here.');

  const other = await context.newPage();
  await administration.logIn(other);
  await other.close();
  // The refused request is expected here.
  expect(trouble.splice(0).filter((line) => !line.includes('403'))).toEqual([]);

  const saved = await editor.save();
  expect(saved.root[0]?.children[0]?.props.text).toBe('Still here');
  expect(trouble.splice(0).filter((line) => !line.includes('403'))).toEqual([]);
});

test('closing asks before changes are lost', async ({ administration, page: tab }) => {
  const editor = await administration.createPage(title);
  await editor.item('Section').click();

  const questions: string[] = [];
  tab.on('dialog', (dialog) => {
    questions.push(dialog.message());
    void (questions.length === 1 ? dialog.dismiss() : dialog.accept());
  });
  await tab.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(editor.wrapper).toBeVisible();
  await editor.close();
  expect(questions).toEqual(Array(2).fill('You have changes that are not saved. Close anyway?'));
});

function element(
  id: string,
  type: string,
  props: Record<string, unknown>,
  children: StoredNode[] = [],
): StoredNode & { version: number } {
  return { id, type, version: 1, props, children };
}

function heading(id: string, text: string): StoredNode {
  return element(id, 'heading', { text });
}

function page(...children: StoredNode[]): string {
  return JSON.stringify({ schemaVersion: 1, root: [element('s1', 'section', {}, children)] });
}

/** Position, size and look of everything inside an element. */
async function looks(container: Locator): Promise<{ look: object; box: number[] }[]> {
  return container.evaluate(async (root) => {
    await root.ownerDocument.fonts.ready;
    const start = root.getBoundingClientRect();
    const view = root.ownerDocument.defaultView as Window;
    const styles = [
      'display', 'color', 'background-color', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height',
      'text-align', 'text-decoration-line', 'margin', 'padding', 'border',
    ]; // prettier-ignore

    return [...root.querySelectorAll('*')].map((item) => {
      const { x, y, width, height } = item.getBoundingClientRect();
      const style = view.getComputedStyle(item);

      return {
        look: {
          tag: item.localName,
          text: item.children.length === 0 ? item.textContent : '',
          style: Object.fromEntries(styles.map((name) => [name, style.getPropertyValue(name)])),
        },
        box: [x - start.x, y - start.y, width, height],
      };
    });
  });
}
