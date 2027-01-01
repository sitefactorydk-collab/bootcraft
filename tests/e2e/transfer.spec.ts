/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { expect, mistakes, test } from './joomla';

const LIST = '/administrator/index.php?option=com_bootcraft&view=pages';

/** tests/joomla/transfer.php does the same between two websites, and tries unsafe files. */
test('a page can be exported and imported', async ({ administration, browserName, page }) => {
  const title = `Transfer (${browserName}, ${Date.now()})`;
  const search = `${LIST}&filter[search]=${encodeURIComponent(title)}`;
  const editor = await administration.createPage(title);
  await editor.load(
    JSON.stringify({
      schemaVersion: 2,
      root: [
        {
          id: 's1',
          type: 'section',
          version: 1,
          props: {},
          children: [{ id: 'h1', type: 'heading', version: 1, props: { text: 'On its way' }, children: [] }],
        },
      ],
    }),
  );
  await editor.close();

  await page.goto(search);
  const toExport = page.getByRole('button', { name: 'Export', exact: true });
  await expect(toExport).toBeDisabled();
  await page.locator('#cb0').check();
  await administration.press(toExport);
  await expect(page.getByRole('heading', { name: 'Bootcraft: Export and import' })).toBeVisible();
  await expect(page.getByRole('checkbox', { name: title })).toBeChecked();
  await expect(page.getByText('No images or other files')).toBeVisible();
  expect(await mistakes(page, 'main')).toEqual([]);

  const download = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Download file' }).click();
  const file = await download;
  expect(file.suggestedFilename()).toMatch(/\.bootcraft\.zip$/);

  // The form can still be used, and a wrong file says why.
  await page.getByLabel('File from an export').setInputFiles({
    name: 'holiday.zip',
    mimeType: 'application/zip',
    buffer: Buffer.from('Hello'),
  });
  await page.getByRole('button', { name: 'Import', exact: true }).click();
  await expect(page.getByText('This is not a file from an export of Bootcraft.')).toBeVisible();

  await expect(page.getByRole('radio', { name: 'Keep the original look' })).toBeChecked();
  await page.getByLabel('File from an export').setInputFiles(await file.path());
  await page.getByRole('button', { name: 'Import', exact: true }).click();
  await expect(page.getByText('These pages were imported. They are not published yet:')).toBeVisible();

  await page.goto(search);
  const rows = page.locator('#pageList tbody tr');
  await expect(rows).toHaveCount(2);
  await rows.last().getByRole('link', { name: 'Edit content' }).click();
  await expect(page.locator('#bootcraft-editor.bootcraft')).toBeAttached();
  await expect(page.frameLocator('.gjs-frame').getByText('On its way')).toBeVisible();
});
