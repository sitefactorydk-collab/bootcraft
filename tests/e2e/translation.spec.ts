/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { Administration, expect, test } from './joomla';

/** tests/joomla/languages.php and the package in tests/fixtures/translation add a few texts in Danish. */
test('a translation is used, and what it leaves out is English', async ({
  administration,
  browser,
  browserName,
  baseURL,
}) => {
  const title = `Translation (${browserName}, ${Date.now()})`;
  await (await administration.createPage(title)).close();

  const context = await browser.newContext({ baseURL: baseURL ?? '', viewport: { width: 1600, height: 900 } });
  const page = await context.newPage();
  await new Administration(page).logIn(page, 'da-DK');
  await page.goto(`/administrator/index.php?option=com_bootcraft&filter[search]=${encodeURIComponent(title)}`);
  await expect(page.getByRole('heading', { name: 'Bootcraft: Sider' })).toBeVisible();
  await page.getByRole('link', { name: title, exact: true }).click();
  await new Administration(page).press(page.getByRole('button', { name: 'Edit page content' }));
  await expect(page.locator('#bootcraft-editor.bootcraft')).toBeAttached();
  await expect(page.locator('#bootcraft-editor')).not.toHaveAttribute('inert');

  // The texts of the editor, and those that come from the definition of an element.
  await expect(page.getByRole('tab', { name: 'Elementer' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Tilføj Image', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Tilføj Overskrift', exact: true }).click();
  await expect(page.locator('.bootcraft-message')).toHaveText('Overskrift added');
  await expect(page.locator('.bootcraft-panel').getByLabel('Niveau', { exact: true })).toBeVisible();

  await page.getByRole('button', { name: 'Saved sections and templates' }).click();
  await expect(page.getByRole('dialog').getByText('Forside', { exact: true })).toBeVisible();
  await expect(page.getByRole('dialog').getByText('Services', { exact: true })).toBeVisible();
  expect(await page.locator('body').innerText()).not.toContain('COM_BOOTCRAFT');

  await context.close();
});
