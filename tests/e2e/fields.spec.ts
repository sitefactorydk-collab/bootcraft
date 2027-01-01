/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { Editor, expect, mistakes, test } from './joomla';

const ADMIN = '/administrator/index.php';

/** The site may be used for more than one run. */
const run = Date.now().toString(36);

test('puts a custom field of Joomla into the layout of an article', async ({ administration, browser, page }) => {
  const label = `Price ${run}`;
  await page.goto(`${ADMIN}?option=com_fields&task=field.add&context=com_content.article`);
  await page.locator('#jform_title').fill(label);
  await administration.press(page.getByRole('button', { name: 'Save', exact: true }));
  await expect(page.getByText('Field saved')).toBeVisible();

  await page.goto(`${ADMIN}?option=com_content&task=article.add`);
  await page.locator('#jform_title').fill(`House ${run}`);
  await page.getByRole('tab', { name: 'Fields' }).click();
  await page.getByLabel(label).fill('450 <b>euros</b>');
  await administration.press(page.getByRole('button', { name: 'Edit with Bootcraft' }));
  const editor = new Editor(page);
  await editor.isReady();

  await editor.item('Heading').click();
  await editor.text.fill('A small house');
  await editor.item('Custom field').click();
  await expect(editor.canvas.getByText('Custom field: nothing to show yet')).toBeVisible();
  await editor.panel.getByLabel('Field', { exact: true }).selectOption({ label });
  const preview = editor.canvas.locator('.bootcraft-custom-field').frameLocator('iframe').locator('body');
  await expect(preview).toContainText(`${label}: 450`);
  expect(await mistakes(page, '.bootcraft-panel')).toEqual([]);
  await editor.panel.getByLabel('Show the label').uncheck();
  await expect(preview).toContainText('450');
  await expect(preview).not.toContainText(label);
  await editor.save();

  const visitor = await (await browser.newContext()).newPage();
  await visitor.goto((await page.getByRole('link', { name: 'View article' }).getAttribute('href')) as string);
  const shown = visitor.locator('.com-bootcraft-article .bootcraft-custom-field');
  await expect(shown).toHaveCount(1);
  expect(await shown.innerText()).toBe((await preview.innerText()).trim());
  await visitor.close();

  // Opened again, the field is still chosen.
  await page.reload();
  await editor.isReady();
  await editor.canvas.locator('.bootcraft-custom-field').click({ position: { x: 2, y: 2 } });
  await expect(editor.panel.getByLabel('Field', { exact: true }).locator('option:checked')).toHaveText(label);
  await page.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Articles', exact: true })).toBeVisible();
});
