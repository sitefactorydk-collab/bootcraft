/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Page } from '@playwright/test';
import { Administration, Editor, expect, test } from './joomla';

/** The site may be used for more than one run. */
const run = Date.now().toString(36);
const heading = (page: Page) => page.getByRole('button', { name: 'Add Heading', exact: true });

/** The preview in the dialog. */
const preview = (page: Page) => page.getByRole('dialog').frameLocator('iframe[title="Preview"]');

test('starts with a template, and restores an earlier version', async ({ administration, page }) => {
  const editor = await administration.createPage('Versions in the browser');
  await page.getByRole('button', { name: 'Start with a template' }).click();
  const dialog = page.getByRole('dialog');

  // With the keyboard: the first one is chosen, and the arrow keys change it.
  await expect(dialog.getByRole('radio', { name: /^About us/ })).toBeFocused();
  await expect(preview(page).getByText('The people behind the name')).toBeVisible();
  await page.keyboard.press('ArrowDown');
  await expect(preview(page).getByText('How to reach us')).toBeVisible();
  await dialog.getByRole('button', { name: 'Add to page' }).press('Enter');
  await expect(editor.message).toHaveText('Contact added to the page');
  await expect(editor.canvas.getByRole('heading', { level: 1 })).toHaveText('How to reach us');
  const first = await editor.save();
  expect(first.root).toHaveLength(3);

  await editor.canvas.getByRole('heading', { level: 1 }).click();
  await editor.text.fill('Write to us');
  await editor.save();

  await page.getByRole('button', { name: 'Versions' }).click();
  const entries = dialog.getByRole('radio');
  await expect(entries).toHaveCount(2);
  await expect(entries.first()).toBeChecked();
  await expect(preview(page).getByText('Write to us')).toBeVisible();
  await page.keyboard.press('ArrowDown');
  await expect(preview(page).getByText('How to reach us')).toBeVisible();
  await dialog.getByRole('button', { name: 'Restore this version' }).click();
  await expect(editor.canvas.getByRole('heading', { level: 1 })).toHaveText('How to reach us');
  await expect(editor.status).toHaveText('Changes not saved');

  expect(await editor.save()).toEqual(first);
  await page.getByRole('button', { name: 'Versions' }).click();
  await expect(entries).toHaveCount(3);
  await page.keyboard.press('Escape');
  await expect(dialog).toHaveCount(0);

  const address = await page.getByRole('link', { name: 'View page' }).getAttribute('href');
  await editor.close();
  await page.goto(address ?? '');
  await expect(page.getByRole('heading', { level: 1, name: 'How to reach us' })).toBeVisible();
});

test('tells who has saved the page in another window', async ({ administration, page, browser, baseURL, trouble }) => {
  const editor = await administration.createPage(`Two windows ${run}`);
  await heading(page).click();
  await editor.text.fill('Start');
  await editor.save();

  const other = await (await browser.newContext({ baseURL })).newPage();
  const second = new Administration(other);
  await second.logIn();
  const theirs = await second.openPage(`Two windows ${run}`);
  await theirs.canvas.getByRole('heading').click();
  await theirs.text.fill('From the other window');
  await theirs.save();

  await editor.canvas.getByRole('heading').click();
  await editor.text.fill('From this window');
  await page.keyboard.press('ControlOrMeta+s');
  const dialog = page.getByRole('dialog', { name: 'This page has been changed in the meantime' });
  await expect(dialog).toContainText('Admin saved this page on');
  await expect(dialog.getByRole('button', { name: 'Keep editing' })).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(editor.status).toHaveText('Not saved');
  await expect(editor.canvas.getByRole('heading')).toHaveText('From this window');

  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await dialog.getByRole('button', { name: 'Show the other version' }).click();
  await expect(editor.canvas.getByRole('heading')).toHaveText('From the other window');
  await page.getByRole('button', { name: 'Undo' }).click();
  await expect(editor.canvas.getByRole('heading')).toHaveText('From this window');
  await editor.save();

  await theirs.canvas.getByRole('heading').click();
  await theirs.text.fill('On purpose');
  await other.getByRole('button', { name: 'Save', exact: true }).click();
  await other.getByRole('button', { name: 'Replace it with mine' }).click();
  await expect(theirs.status).toHaveText('Saved');
  await other.getByRole('button', { name: 'Versions' }).click();
  await expect(other.getByRole('dialog').getByRole('radio')).toHaveCount(4);
  await other.context().close();

  await page.reload();
  await new Editor(page).isReady();
  await expect(editor.canvas.getByRole('heading')).toHaveText('On purpose');
  await editor.close();

  // Browsers report every answer of this kind.
  expect(trouble.filter((text) => !text.includes('409 (Conflict)'))).toEqual([]);
  trouble.length = 0;
});

test('uses a saved section on another page', async ({ administration, page }) => {
  const editor = await administration.createPage('Where the section comes from');
  await heading(page).click();
  await editor.text.fill('Our opening hours');
  await editor.panel.getByRole('button', { name: 'Section', exact: true }).click();
  await expect(editor.panel.getByRole('heading', { name: 'Section', exact: true })).toBeVisible();
  await editor.panel.getByRole('tab', { name: 'Style' }).click();
  await editor.panel.locator('summary', { hasText: 'Spacing' }).click();
  await editor.panel.locator('[data-setting="style-paddingTop"]').getByRole('spinbutton').fill('50');
  await editor.panel.getByRole('button', { name: 'Save to library' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByLabel('Name')).toHaveValue('Our opening hours');
  await dialog.getByLabel('Name').fill('Opening hours');
  await page.keyboard.press('Tab');
  await page.keyboard.press('Enter');
  await expect(editor.message).toHaveText('Opening hours saved to the library');
  const [original] = (await editor.save()).root;
  await editor.close();

  await administration.createPage('Where it is used');
  await heading(page).click();
  await page.getByRole('button', { name: 'Saved sections and templates' }).click();
  await expect(dialog.getByRole('radio', { name: /^Opening hours/ })).toBeChecked();
  await expect(preview(page).getByText('Our opening hours')).toBeVisible();
  await dialog.getByRole('button', { name: 'Add to page' }).click();
  await expect(editor.canvas.getByText('Our opening hours')).toBeVisible();
  const { root } = await editor.save();

  expect(root).toHaveLength(2);
  expect(root[1]?.styles).toEqual(original?.styles);
  expect(root[1]?.children[0]?.props).toEqual(original?.children[0]?.props);
  expect(root[1]?.id).not.toBe(original?.id);

  await page.getByRole('button', { name: 'Saved sections and templates' }).click();
  await dialog.getByRole('button', { name: 'Delete from the library' }).click();
  await dialog.getByRole('button', { name: 'Press again to delete it for good' }).click();
  await expect(dialog.getByRole('radio', { name: /^Opening hours/ })).toHaveCount(0);
  await dialog.getByRole('button', { name: 'Cancel' }).click();
  await expect(editor.canvas.getByText('Our opening hours')).toBeVisible();
  await editor.close();
});

test('the preview of a template is what visitors get', async ({ administration, page }) => {
  const editor = await administration.createPage('Template on the page');
  await page.getByRole('button', { name: 'Start with a template' }).click();
  await page.getByRole('radio', { name: /^Contact/ }).check();
  await expect(preview(page).getByText('How to reach us')).toBeVisible();
  const before = await preview(page).locator('body > div').innerHTML();
  await page.getByRole('dialog').getByRole('button', { name: 'Add to page' }).click();
  await editor.save();
  const address = await page.getByRole('link', { name: 'View page' }).getAttribute('href');
  await editor.close();
  const html = await (await page.request.get(address ?? '')).text();

  // Every element has got a new id, and ids are all that may be different.
  const plain = (text: string) =>
    text.replace(/(bootcraft-[a-z]+-|#bootcraft-)[\w-]+|\s+/g, (found) => (found.trim() === '' ? ' ' : 'id'));
  const after = await page.evaluate((text) => {
    const found = new DOMParser().parseFromString(text, 'text/html').querySelector('.com-bootcraft-page');

    return found?.innerHTML ?? '';
  }, html);
  expect(plain(after).trim()).toBe(plain(before).trim());
});
