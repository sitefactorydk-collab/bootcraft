/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { readFileSync } from 'node:fs';
import { App, switchAiAccessOn } from './app';
import { expect, looks, test } from './joomla';

/** The example in the guide, which AI apps learn from. */
const GUIDE = readFileSync('packages/mcp/resources/element-guide.md', 'utf8');
const EXAMPLE = JSON.parse(/```json\n(.*?)```/s.exec(GUIDE)?.[1] ?? '') as Record<string, unknown>;

test('an AI app makes an element, a person approves it and uses it', async ({
  administration,
  page,
  browser,
  browserName,
  baseURL,
}) => {
  test.slow();
  const name = `prices-${browserName}-${Date.now()}`;
  const title = `Prices ${name}`;
  const element = JSON.parse(JSON.stringify(EXAMPLE).replaceAll('custom-price-list', `custom-${name}`)) as object;
  let review = '';

  await test.step('allow an app to make elements', async () => {
    await switchAiAccessOn(administration);
    await page.goto('/administrator/index.php?option=com_sfpagebuilder&view=ai');
    const address = await page.getByLabel('Address for the AI app').inputValue();
    const app = new App(address, new URL('/index.php', page.url()).href);
    await page.goto(await app.start(name));
    const elements = page.getByRole('checkbox', { name: 'Also make new elements' });
    await expect(elements).not.toBeChecked();
    await elements.check();
    await page.getByRole('button', { name: 'Allow', exact: true }).click();
    await page.waitForURL('**/index.php?code=*');
    await app.finish(new URL(page.url()).searchParams.get('code') ?? '');

    const { result } = await app.use('create_custom_element', { ...element, name, title });
    expect(result.status).toBe('draft');
    review = result.reviewUrl as string;
  });

  await test.step('look at the draft and approve it', async () => {
    await page.goto(review);
    await expect(page.getByRole('heading', { name: `Custom element: ${title}` })).toBeVisible();
    const preview = page.frameLocator('iframe[title="Preview"]');
    await expect(preview.getByRole('heading', { name: 'Our prices' })).toBeVisible();
    // In the look of the website, with the CSS of the draft.
    await expect(preview.locator(`.custom-${name}-items`)).toHaveCSS('display', 'grid');
    await expect(preview.locator('.is-highlighted')).toHaveCSS('border-left-color', 'rgb(11, 107, 97)');
    await expect(preview.locator('.com-sfpagebuilder-page, body > div').first()).not.toHaveCSS('font-family', /Times/);
    await page.getByRole('button', { name: 'Approve' }).click();
    await expect(page.getByText('The element is approved, and pages can use it.').first()).toBeVisible();
  });

  await test.step('use it in the editor, where it looks like on the public page', async () => {
    const editor = await administration.createPage(title);
    await editor.item(title).click();
    await editor.panel.getByRole('textbox', { name: 'Heading' }).fill('Haircuts');
    await editor.panel.getByRole('button', { name: 'Add Entry' }).click();
    await editor.panel.getByRole('textbox', { name: 'Name' }).fill('Short');
    await editor.panel.getByRole('textbox', { name: 'Price' }).fill('€ 30');
    await editor.panel.getByRole('checkbox', { name: 'Highlight' }).check();
    await expect(editor.canvas.getByRole('heading', { name: 'Haircuts' })).toBeVisible();
    await expect(editor.canvas.locator(`.custom-${name}-items`)).toHaveCSS('display', 'grid');

    const saved = await editor.save();
    expect(saved.root[0]?.children[0]?.type).toBe(`custom/${name}`);

    const id = new URL(page.url()).searchParams.get('id');
    const site = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    await site.goto(`${baseURL}/index.php?option=com_sfpagebuilder&view=page&tmpl=component&id=${id}`);
    await expect(site.getByRole('heading', { name: 'Haircuts' })).toBeVisible();
    const visible = await looks(site.locator('.com-sfpagebuilder-page'));
    expect(visible.length).toBeGreaterThan(5);
    await expect(async () => {
      expect((await looks(editor.wrapper)).map(({ look }) => look)).toEqual(visible.map(({ look }) => look));
    }).toPass({ timeout: 15_000 });
    await site.context().close();
    await editor.close();
  });
});

test('nothing in the preview of a draft can run', async ({ administration, page }) => {
  await switchAiAccessOn(administration);
  await page.goto('/administrator/index.php?option=com_sfpagebuilder&view=elements');
  const definition = {
    type: `custom/evil-${Date.now()}`,
    version: 1,
    title: '<img src=x onerror="document.title=1">',
    description: '</script><script>document.title = 2</script>',
    group: 'content',
    children: [],
    settings: {
      text: {
        type: 'text',
        title: 'Text',
        description: 'A text.',
        maxLength: 200,
        default: '</style></iframe><script>parent.document.title = 3</script>',
      },
    },
    template: { tag: 'p', content: [{ text: 'text' }] },
  };
  const file = {
    format: 'sf-page-builder-element',
    formatVersion: 1,
    definition,
    css: '',
    script: 'parent.document.title = "4"; document.title = "5";',
  };
  await page.getByLabel('File').setInputFiles({
    name: 'evil.json',
    mimeType: 'application/json',
    buffer: Buffer.from(JSON.stringify(file)),
  });
  await page.getByRole('button', { name: 'Import as a draft' }).click();
  await expect(page.getByText('This element brings new JavaScript.')).toBeVisible();
  const preview = page.frameLocator('iframe[title="Preview"]');
  await expect(preview.getByText('parent.document.title = 3')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Custom element: <img src=x' })).toBeVisible();
  await expect(page).toHaveTitle(/^SF Page Builder: Custom element/);
  await page.getByRole('button', { name: 'Discard draft' }).click();
  await expect(page.getByText('The draft was discarded.')).toBeVisible();
});
