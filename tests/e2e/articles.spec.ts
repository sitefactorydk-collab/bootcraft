/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Locator, Page } from '@playwright/test';
import type { Administration } from './joomla';
import { Editor, expect, mistakes, test } from './joomla';

const ADMIN = '/administrator/index.php';

/** The site may be used for more than one run. */
const run = Date.now().toString(36);

const openButton = (page: Page) => page.getByRole('button', { name: 'Edit with Bootcraft' });
const textEditor = (page: Page) => page.frameLocator('iframe[id^="jform_articletext"]').locator('body');

/** Joomla's text editor starts some time after the form. */
async function write(page: Page, html: string): Promise<void> {
  await expect(textEditor(page)).toBeVisible();
  await page.evaluate((content) => {
    const { tinymce } = window as unknown as { tinymce: { activeEditor: { setContent(html: string): void } } };
    tinymce.activeEditor.setContent(content);
  }, html);
}

async function startArticle(page: Page, title: string): Promise<void> {
  await page.goto(`${ADMIN}?option=com_content&task=article.add`);
  await page.locator('#jform_title').fill(title);
}

async function openEditor(administration: Administration, button: Locator): Promise<Editor> {
  await administration.press(button);
  await expect(administration.page.getByRole('heading', { name: 'Article editor' })).toBeVisible();
  const editor = new Editor(administration.page);
  await editor.isReady();

  return editor;
}

test('builds an article, shows it, and goes back to the text', async ({ administration, browser, page }) => {
  const title = `Article in the browser ${run}`;
  await startArticle(page, title);
  await write(
    page,
    '<h2>Our bakery</h2><p>We bake <strong>every</strong> morning at five.</p><p>See <a href="index.php">the start</a> &amp; come by.</p>',
  );

  // Without a title, the form is not sent, and the normal buttons still do what they say.
  await page.locator('#jform_title').fill('');
  await administration.press(openButton(page));
  await expect(page.locator('#jform_title')).toHaveClass(/invalid/);
  await expect(page.locator('input[name="bootcraft_action"]')).toHaveCount(0);
  await page.locator('#jform_title').fill(title);

  let editor = await openEditor(administration, openButton(page));
  await expect(editor.canvas.getByText('We bake every morning at five.')).toBeVisible();
  await expect(editor.status).toHaveText('Changes not saved');
  const view = await page.getByRole('link', { name: 'View article' }).getAttribute('href');

  // Without the session of the administrator.
  const visitor = await (await browser.newContext()).newPage();
  await visitor.goto(view as string);
  await expect(visitor.getByText('We bake every morning at five.')).toBeVisible();
  await expect(visitor.locator('.com-bootcraft-article')).toHaveCount(0);

  await editor.item('Accordion').click();
  await expect(editor.canvas.locator('.accordion')).toBeVisible();
  const stored = await editor.save();
  expect(stored.root[0]?.children.map(({ type }) => type)).toEqual(['text', 'accordion']);

  await visitor.reload();
  const layout = visitor.locator('.com-content-article__body .com-bootcraft-article');
  await expect(layout.locator('.accordion')).toBeVisible();
  await expect(layout.getByText('We bake every morning at five.')).toHaveCount(1);
  await expect(visitor.getByRole('heading', { name: title })).toBeVisible();
  expect(await mistakes(visitor, '.com-bootcraft-article')).toEqual([]);
  // The accordion works, so its JavaScript is there.
  const panel = layout.locator('.accordion-button').last();
  const before = await panel.getAttribute('aria-expanded');
  await panel.click();
  await expect(panel).not.toHaveAttribute('aria-expanded', before as string);

  await page.getByRole('button', { name: 'Article settings' }).click();
  await expect(page.locator('#jform_title')).toHaveValue(title);
  await expect(page.getByText('This article is made with Bootcraft.')).toBeVisible();
  await expect(page.locator('#jform_articletext_ifr')).toHaveCount(0);
  expect(await mistakes(page, '#item-form [data-bootcraft-article="switch-off"]')).toEqual([]);

  // Back to the text. Joomla's editor may write the HTML in its own way, but it says the same.
  await administration.press(page.getByRole('button', { name: 'Use the normal text editor' }));
  await expect(textEditor(page)).toContainText('We bake every morning at five.');
  await visitor.reload();
  await expect(visitor.locator('.com-bootcraft-article')).toHaveCount(0);
  await expect(visitor.getByText('We bake every morning at five.')).toBeVisible();

  await administration.press(page.locator('#toolbar-apply button, joomla-toolbar-button[task="article.apply"] button'));
  await expect(page.getByText('Article saved.')).toBeVisible();
  editor = await openEditor(administration, openButton(page));
  await expect(editor.canvas.locator('.accordion')).toBeVisible();
  await editor.save();
  await page.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Articles', exact: true })).toBeVisible();
  await visitor.reload();
  await expect(visitor.locator('.com-bootcraft-article .accordion')).toBeVisible();
  await visitor.close();
});

test('asks what to start with after the text was changed', async ({ administration, page }) => {
  const title = `Changed article ${run}`;
  await startArticle(page, title);
  let editor = await openEditor(administration, openButton(page));
  await editor.item('Heading').click();
  await editor.text.fill('From the layout');
  await editor.save();

  await page.getByRole('button', { name: 'Article settings' }).click();
  await administration.press(page.getByRole('button', { name: 'Use the normal text editor' }));
  await write(page, '<p>Somebody wrote this.</p><table><tbody><tr><td><strong>A</strong></td></tr></tbody></table>');
  await administration.press(openButton(page));

  await expect(page.getByRole('heading', { name: title })).toBeVisible();
  await expect(page.getByText('was changed without Bootcraft')).toBeVisible();
  expect(await mistakes(page, 'main')).toEqual([]);
  await page.getByRole('link', { name: 'Start with the text of the article' }).click();
  editor = new Editor(page);
  await editor.isReady();
  await expect(editor.canvas.getByText('Somebody wrote this.')).toBeVisible();

  page.once('dialog', (dialog) => void dialog.accept());
  await page.goBack();
  await page.getByRole('link', { name: 'Use the last layout' }).click();
  await editor.isReady();
  await expect(editor.canvas.getByRole('heading', { name: 'From the layout' })).toBeVisible();
  await editor.save();
});
