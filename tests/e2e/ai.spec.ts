/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { App, switchAiAccessOn } from './app';
import { Editor, expect, outlineOf, test } from './joomla';

const ADMIN = '/administrator/index.php';

test('connect an AI app, open its page in the editor, and withdraw access', async ({ administration, page }) => {
  const { browserName } = test.info().project.use as { browserName?: string };
  const name = `App ${String(browserName)} ${String(Date.now())}`;
  let app: App;

  await test.step('switch AI access on', async () => {
    await switchAiAccessOn(administration);
    await administration.press(page.getByRole('link', { name: 'AI access' }));
    await expect(page.getByRole('heading', { name: 'SF Page Builder: AI access' })).toBeVisible();
  });

  await test.step('answer the question of the app', async () => {
    const address = await page.getByLabel('Address for the AI app').inputValue();

    // The app is not there, so the home page takes its place.
    app = new App(address, new URL('/index.php', page.url()).href);
    await page.goto(await app.start(name));
    await expect(page.getByRole('heading', { name: `Allow "${name}" to work with your pages?` })).toBeVisible();
    await expect(page.getByRole('radio', { name: 'Read, create and change unpublished pages' })).toBeChecked();
    await page.getByRole('button', { name: 'Allow', exact: true }).press('Enter');
    await page.waitForURL('**/index.php?code=*');
    await app.finish(new URL(page.url()).searchParams.get('code') ?? '');
  });

  await test.step('open and save the page that the app has made', async () => {
    const { result } = await app.use('create_page', {
      title: name,
      elements: [
        {
          type: 'section',
          children: [
            { type: 'heading', props: { text: 'Written by AI', level: 1 } },
            { type: 'row', children: [{ type: 'column', children: [{ type: 'button', props: { label: 'Go' } }] }] },
          ],
        },
      ],
    });
    expect(result.status).toBe('unpublished');

    await page.goto(result.editorUrl as string);
    const editor = new Editor(page);
    await editor.isReady();
    await expect(editor.canvas.getByRole('heading', { level: 1, name: 'Written by AI' })).toBeVisible();

    const saved = await editor.save();
    expect(saved.root.map(outlineOf)).toEqual([{ section: ['heading', { row: [{ column: ['button'] }] }] }]);
    expect(saved.root).toEqual(result.elements);
    await editor.close();
  });

  await test.step('withdraw access', async () => {
    await page.goto(`${ADMIN}?option=com_sfpagebuilder&view=ai`);
    await page.getByRole('button', { name: `Withdraw access: ${name}` }).click();
    await expect(page.getByText('The app has no access any more.')).toBeVisible();
    await expect(page.getByRole('rowheader', { name })).toHaveCount(0);
    expect((await app.use('list_pages', {})).status).toBe(401);
  });
});
