/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import type { Editor } from './joomla';
import { expect, looks, test } from './joomla';

/** Styles for every screen size, and global colours and fonts. */
let title = '';

test.beforeEach(({ browserName }, { title: name }) => {
  title = `${name} (${browserName}, ${Date.now()})`;
});

/** Every screen size of Bootstrap, with the preview that shows it. */
const SIZES = [
  ['phone', 375],
  ['largePhone', 576],
  ['tablet', 768],
  ['laptop', 992],
  ['desktop', 1280],
  ['wide', 1400],
] as const;

/** Removes all global colours and fonts, and adds these. The button "Save" of the dialog does the rest. */
async function fillDesign(page: Page, colours: [string, string][], fonts: string[] = []): Promise<void> {
  await page.getByRole('button', { name: 'Colours and fonts' }).click();
  const dialog = page.getByRole('dialog', { name: 'Colours and fonts' });

  while ((await dialog.locator('.bootcraft-item').count()) > 0) {
    const entry = dialog.locator('.bootcraft-item').first();
    await entry.evaluate((element: HTMLDetailsElement) => (element.open = true));
    await entry.getByRole('button', { name: 'Delete' }).click();
  }

  for (const [name, value] of colours) {
    await dialog.getByRole('button', { name: 'Add Colour' }).click();
    await page.keyboard.type(name);
    await dialog.locator('.bootcraft-item').last().locator('.bootcraft-color input[type="text"]').fill(value);
  }

  for (const name of fonts) {
    await dialog.getByRole('button', { name: 'Add Font' }).click();
    await page.keyboard.type(name);
    await dialog.getByLabel('Kind').last().selectOption('Serif');
  }

  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(dialog).toBeHidden();
}

async function openGroup(editor: Editor, name: string): Promise<void> {
  const group = editor.panel
    .locator('details.bootcraft-group')
    .filter({ has: editor.page.locator('summary', { hasText: name }) });

  if ((await group.getAttribute('open')) === null) {
    await group.locator('summary').click();
  }
}

const setting = (editor: Editor, name: string) => editor.panel.locator(`[data-setting="style-${name}"]`);
const idOf = (page: Page) => new URL(page.url()).searchParams.get('id');

test('styles look the same in the preview and on the public page at every screen size', async ({
  administration,
  page: tab,
  baseURL,
  browserName,
}) => {
  const editor = await administration.createPage(title);
  await fillDesign(
    tab,
    [
      ['Brand', '#0b6b61'],
      ['Light', '#eef6f5'],
    ],
    ['Headings'],
  );
  await tab.reload();
  await editor.isReady();
  const ids = await tab.evaluate(() => {
    const { Joomla } = window as unknown as {
      Joomla: { getOptions(name: string): { design: { design: Record<string, { id: string }[]> } } };
    };
    const { colors = [], fonts = [] } = Joomla.getOptions('com_bootcraft.editor').design.design;

    return { brand: colors[0]?.id ?? '', light: colors[1]?.id ?? '', headings: fonts[0]?.id ?? '' };
  });
  const content = readFileSync('tests/fixtures/pages/styles.json', 'utf8');
  await editor.load(
    content.replace(/global:(brand|light|headings)/g, (_, name: keyof typeof ids) => `global:${ids[name]}`),
  );

  const site = await tab.context().newPage();
  const seen = new Set<string>();

  for (const [device, width] of SIZES) {
    await editor.preview(device);
    await site.setViewportSize({ width, height: 900 });
    await site.goto(`${baseURL}/index.php?option=com_bootcraft&view=page&tmpl=component&id=${idOf(tab)}`);
    const visible = await looks(site.locator('.com-bootcraft-page'));
    seen.add(JSON.stringify(visible));

    // A known problem, see decision 0021: the preview of WebKit does not notice the step from "desktop" to "wide".
    if (browserName === 'webkit' && device === 'wide') {
      continue;
    }

    await expect(async () => {
      const shown = await looks(editor.wrapper);
      expect(shown.map(({ look }) => look)).toEqual(visible.map(({ look }) => look));
      const offsets = shown.flatMap(({ box }, i) => box.map((value, n) => Math.abs(value - (visible[i]?.box[n] ?? 0))));
      expect(Math.max(...offsets)).toBeLessThan(1);
    }).toPass({ timeout: 15_000 });
  }

  // Otherwise, the comparison would prove nothing: the sample has different values for all of them.
  expect(seen.size).toBe(SIZES.length);

  await site.setViewportSize({ width: 768, height: 900 });
  await site.reload();
  await expect(site.locator('section')).toHaveCSS('padding-top', '80px');
  await expect(site.locator('section')).toHaveCSS('background-color', 'rgb(238, 246, 245)');
  await expect(site.getByText('Styled')).toHaveCSS('color', 'rgb(11, 107, 97)');
  await expect(site.getByText('Styled')).toHaveCSS('font-family', /^Georgia/);
  // Bootstrap has its own colours for a button under the mouse.
  await site.getByRole('link', { name: 'Go' }).hover();
  await expect(site.getByRole('link', { name: 'Go' })).toHaveCSS('background-color', 'rgb(170, 0, 0)');
});

test('style an element for all screens and for larger ones', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await fillDesign(page, [['Brand', '#0b6b61']]);
  await editor.item('Heading').click();
  await page.keyboard.type('Hello');
  await editor.panel.getByRole('tab', { name: 'Style' }).click();
  await openGroup(editor, 'Spacing');
  await openGroup(editor, 'Text');

  const heading = editor.canvas.getByText('Hello');
  const top = setting(editor, 'paddingTop').getByRole('spinbutton');
  await top.fill('20');
  await setting(editor, 'textColor').getByRole('combobox').selectOption('Brand');
  await expect(heading).toHaveCSS('padding-top', '20px');
  await expect(heading).toHaveCSS('color', 'rgb(11, 107, 97)');

  await setting(editor, 'size').getByRole('combobox').selectOption('From 768 px');
  await expect(page.getByLabel('Preview size')).toHaveValue('tablet');
  await expect(top).toHaveAttribute('placeholder', '20');
  await top.fill('60');
  await expect(heading).toHaveCSS('padding-top', '60px');
  await editor.preview('phone');
  await expect(heading).toHaveCSS('padding-top', '20px');

  await page.keyboard.press('ControlOrMeta+z');
  await editor.preview('tablet');
  await expect(heading).toHaveCSS('padding-top', '20px');
  await page.keyboard.press('ControlOrMeta+Shift+z');
  await expect(heading).toHaveCSS('padding-top', '60px');

  const saved = await editor.save();
  expect(saved.root[0]?.children[0]?.styles).toEqual({
    paddingTop: { base: 20, md: 60 },
    textColor: { base: expect.stringMatching(/^global:/) as unknown },
  });
  await editor.close();
});

test('a global colour changes every page that uses it', async ({ administration, page, baseURL }) => {
  const names = [`${title} 1`, `${title} 2`] as const;
  const addresses: string[] = [];

  for (const name of names) {
    const editor = await administration.createPage(name);

    if (addresses.length === 0) {
      await fillDesign(page, [['Brand', '#0b6b61']]);
    }

    await editor.item('Heading').click();
    await page.keyboard.type('Hello');
    await editor.panel.getByRole('tab', { name: 'Style' }).click();
    await openGroup(editor, 'Text');
    await setting(editor, 'textColor').getByRole('combobox').selectOption('Brand');
    await editor.save();
    addresses.push(`${baseURL}/index.php?option=com_bootcraft&view=page&id=${idOf(page)}`);
    await editor.close();
  }

  const visitor = await page.context().newPage();

  for (const address of addresses) {
    await visitor.goto(address);
    await expect(visitor.getByRole('heading', { name: 'Hello' })).toHaveCSS('color', 'rgb(11, 107, 97)');
  }

  const editor = await administration.openPage(names[0]);
  await page.getByRole('button', { name: 'Colours and fonts' }).click();
  const dialog = page.getByRole('dialog', { name: 'Colours and fonts' });
  await dialog.locator('.bootcraft-item summary').first().click();
  await dialog.locator('.bootcraft-color input[type="text"]').first().fill('#aa0000');
  await dialog.getByRole('button', { name: 'Save' }).click();
  // In the preview at once, and the page itself has no changes.
  await expect(editor.canvas.getByText('Hello')).toHaveCSS('color', 'rgb(170, 0, 0)');
  await expect(editor.status).toHaveText('');

  for (const address of addresses) {
    await visitor.goto(address);
    await expect(visitor.getByRole('heading', { name: 'Hello' })).toHaveCSS('color', 'rgb(170, 0, 0)');
  }

  await editor.close();
});

test('a hidden element can be found and shown again', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.item('Heading').click();
  await page.keyboard.type('Hello');
  await editor.panel.getByRole('tab', { name: 'Style' }).click();
  await openGroup(editor, 'Visibility');
  await setting(editor, 'visibility').getByRole('combobox').selectOption('Hidden');
  await expect(editor.canvas.getByText('Hello')).toBeHidden();

  await editor.panel.getByRole('button', { name: 'Page', exact: true }).click();
  await page.getByRole('tab', { name: 'Layers' }).click();
  await editor.tree.getByRole('treeitem', { name: 'Heading: Hello (hidden at this size)' }).click();
  await setting(editor, 'visibility').getByRole('combobox').selectOption('Shown');
  await expect(editor.canvas.getByText('Hello')).toBeVisible();
  await editor.save();
  await editor.close();
});
