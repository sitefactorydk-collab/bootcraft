/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { expect, looks, test } from './joomla';

/** Icon, list, divider, spacer, quote, alert, badge, card, button group and table. */
let title = '';

test.beforeEach(({ browserName }, { title: name }) => {
  title = `${name} (${browserName}, ${Date.now()})`;
});

const visit = (page: Page) =>
  page.goto(
    `/index.php?option=com_bootcraft&view=page&id=${new URL(page.url()).searchParams.get('id')}&tmpl=component`,
  );

/** The sample page, with pictures that every new Joomla site has. */
const sample = () =>
  readFileSync(new URL('../fixtures/pages/blocks.json', import.meta.url), 'utf8')
    .replace(/images\/\w+\.jpg/g, 'images/sampledata/cassiopeia/nasa1-400.jpg')
    // Their real size, so that nothing depends on whether they are loaded already.
    .replace(/"(width|height)": \d+/g, (all, name: string) => (/: (1200|800)$/.test(all) ? `"${name}": 400` : all));

test('the same look in the preview and on the public page at every screen size', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.load(sample());
  const id = new URL(page.url()).searchParams.get('id');
  const visitor = await page.context().newPage();
  await visitor.goto(`/index.php?option=com_bootcraft&view=page&id=${id}&tmpl=component`);
  const shown = editor.canvas.locator('[data-gjs-type="wrapper"]');

  // Elements without content have a notice in the editor, which visitors do not get.
  await shown.evaluate((root) =>
    root.querySelectorAll('[data-bootcraft-placeholder]').forEach((notice) => notice.setAttribute('hidden', '')),
  );
  await editor.canvas.locator('body').evaluate((body) => {
    const style = body.ownerDocument.createElement('style');
    style.textContent = '[data-bootcraft-placeholder] { display: none !important }';
    body.ownerDocument.head.append(style);
  });

  for (const [device, width] of [
    ['phone', 375],
    ['largePhone', 576],
    ['tablet', 768],
    ['laptop', 992],
    ['desktop', 1280],
    ['wide', 1400],
  ] as const) {
    await editor.preview(device);
    await visitor.setViewportSize({ width, height: 900 });

    for (const image of await visitor.locator('.com-bootcraft-page img').all()) {
      await image.scrollIntoViewIfNeeded();
      await expect(image).toHaveJSProperty('complete', true);
    }

    await expect(async () => {
      const [inEditor, onPage] = await Promise.all([looks(shown), looks(visitor.locator('.com-bootcraft-page'))]);
      const visible = inEditor.filter(({ look }) => !JSON.stringify(look).includes('nothing to show yet'));
      expect(visible.length).toBe(onPage.length);
      expect(visible.map(({ look }) => look)).toEqual(onPage.map(({ look }) => look));
      visible.forEach(({ box }, i) =>
        box.forEach((value, side) => expect(Math.abs(value - (onPage[i]?.box[side] as number))).toBeLessThan(1.5)),
      );
    }, `at ${width} px`).toPass({ timeout: 20_000 });
  }

  // The comparison does not notice if both are wrong in the same way.
  const beside = visitor.locator('.bootcraft-card-beside');
  const image = await beside.locator('img').boundingBox();
  const body = await beside.locator('.card-body').boundingBox();
  expect(body?.x).toBeGreaterThanOrEqual((image?.x ?? 0) + (image?.width ?? 0) - 1);
  expect(Math.abs((body?.y ?? 0) - (image?.y ?? 0))).toBeLessThan(2);
  await expect(beside).toHaveCSS('margin-bottom', '16px');

  // Nothing is wider than the screen.
  await visitor.setViewportSize({ width: 320, height: 800 });
  expect(await visitor.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
});

test('an icon is chosen with the keyboard and shown', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.item('Icon').click();
  await editor.panel.locator('.bootcraft-icons summary').focus();
  await page.keyboard.press('Enter');
  await editor.panel.getByLabel('Search for an icon').fill('call phone contact');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Space');
  await expect(editor.panel.locator('.bootcraft-icons summary')).toHaveText('Telephone');
  await editor.panel.getByLabel('Meaning').fill('Call us');
  await editor.panel.locator('[data-setting="link"]').getByLabel('Link', { exact: true }).fill('tel:+4512345678');

  const stored = await editor.save();
  expect(stored.root[0]?.children[0]?.props).toMatchObject({ icon: 'telephone', label: 'Call us' });
  await visit(page);
  const link = page.getByRole('link', { name: 'Call us' });
  await expect(link.locator('svg')).toBeVisible();
  expect(await link.locator('svg').boundingBox()).toMatchObject({ width: 48, height: 48 });
});

test('a table is typed and pasted into the grid', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.item('Table').click();
  const cell = (row: number, column: number) =>
    editor.panel.getByRole('textbox', { name: `Row ${row}, column ${column}`, exact: true });

  await cell(1, 1).fill('Day');
  await page.keyboard.press('Tab');
  await page.keyboard.type('Open');
  await cell(1, 3).focus();
  await editor.panel.getByRole('button', { name: 'Delete column' }).click();
  await expect(cell(1, 3)).toHaveCount(0);

  // As a spreadsheet copies cells. Only a real copy works in every browser.
  await cell(1, 1).focus();
  await page.keyboard.press('ControlOrMeta+a');
  await page.evaluate(() => {
    const copy = (event: ClipboardEvent) => {
      event.clipboardData?.setData('text/plain', 'Monday\t9 to 17\nSaturday\t10 to 14\nSunday\tClosed\n');
      event.preventDefault();
    };
    document.addEventListener('copy', copy, { once: true });
  });
  await page.keyboard.press('ControlOrMeta+c');
  await cell(2, 1).focus();
  await page.keyboard.press('ControlOrMeta+v');
  await expect(cell(4, 2)).toHaveValue('Closed');
  await editor.panel.getByLabel('Caption').fill('Opening hours');
  await expect(editor.canvas.locator('tbody tr')).toHaveCount(3);
  await editor.save();
  await visit(page);

  const table = page.getByRole('table', { name: 'Opening hours' });
  await expect(table.getByRole('columnheader')).toHaveText(['Day', 'Open']);
  await expect(table.getByRole('row')).toHaveText(['DayOpen', 'Monday9 to 17', 'Saturday10 to 14', 'SundayClosed']);
});

test('every new element can be added and says what is missing', async ({ administration }) => {
  const editor = await administration.createPage(title);

  for (const name of ['List', 'Quote', 'Alert', 'Badge', 'Card', 'Button group']) {
    await editor.item(name).click();
    await expect(editor.canvas.getByText(`${name}: nothing to show yet`)).toBeVisible();
  }

  for (const [name, selector] of [
    ['Divider', '.bootcraft-divider'],
    ['Spacer', '.bootcraft-spacer'],
    ['Table', '.bootcraft-table'],
    ['Icon', '.bootcraft-icon'],
  ] as const) {
    await editor.item(name).click();
    await expect(editor.canvas.locator(selector).first()).toBeVisible();
  }

  const stored = await editor.save();
  expect(stored.root[0]?.children).toHaveLength(10);
});
