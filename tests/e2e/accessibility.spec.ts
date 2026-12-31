/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { readdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import type { Locator, Page } from '@playwright/test';
import type axe from 'axe-core';
import { expect, test } from './joomla';

/**
 * Checks everything that a program can find about WCAG 2.2 AA: on public pages, in the editor and on our screens in the
 * administration. That is only a part. docs/user-tests/2.6b-screen-reader.md is for the rest.
 */
const AXE = readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8');
const RULES = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const ADMIN = '/administrator/index.php';

let title = '';

test.beforeEach(({ browserName }, { title: name }) => {
  title = `${name} (${browserName}, ${Date.now()})`;
});

/** @param root Only what is inside is checked, because the rest belongs to Joomla. */
async function mistakes(page: Page, root: string): Promise<string[]> {
  await page.evaluate(AXE);

  return page.evaluate(
    async ({ root, rules }) => {
      const { axe: tool } = window as unknown as { axe: typeof axe };
      const { violations } = await tool.run(
        { include: [[root]], exclude: [['iframe']] },
        { runOnly: { type: 'tag', values: rules } },
      );

      // The name of a layer is its own, and not that of the layers inside. The name of an element in the list is its
      // title, and its description belongs to it as a description.
      const isRight = (id: string, target: unknown) =>
        id === 'label-content-name-mismatch' &&
        document.querySelector(String(target))?.matches('[role="treeitem"], .bootcraft-elements [role="button"]');

      return violations.flatMap(({ id, nodes }) =>
        nodes
          .filter(({ target }) => !isRight(id, target))
          .map(
            ({ target, failureSummary, html }) => `${id}: ${String(target)} ${html.slice(0, 160)} ${failureSummary}`,
          ),
      );
    },
    { root, rules: RULES },
  );
}

async function check(page: Page, root: string, state: string): Promise<void> {
  expect.soft(await mistakes(page, root), state).toEqual([]);
}

const address = (page: Page) =>
  `/index.php?option=com_bootcraft&view=page&id=${new URL(page.url()).searchParams.get('id')}`;
const read = (path: string): string => readFileSync(new URL(path, import.meta.url), 'utf8');
const files = (path: string): string[] =>
  readdirSync(new URL(path, import.meta.url)).filter((file) => file.endsWith('.json'));

const PAGES = [
  ...files('../fixtures/pages').map((file) => [file, read(`../fixtures/pages/${file}`)] as const),
  ...files('../../packages/elements/templates').map((file) => {
    const { page } = JSON.parse(read(`../../packages/elements/templates/${file}`)) as { page: object };

    return [`template ${file}`, JSON.stringify(page)] as const;
  }),
];
const node = (id: string, type: string, props: object = {}, children: object[] = [], styles = {}) => ({
  id,
  type,
  version: 1,
  props,
  styles,
  children,
});
const pageOf = (...children: object[]) =>
  JSON.stringify({ schemaVersion: 2, root: [node('s', 'section', {}, children)] });

/** The sample pages name files that no website has. */
async function giveFiles(page: Page): Promise<void> {
  const picture =
    '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="500"><rect width="100%" height="100%"/></svg>';
  const film = (name: string) => fileURLToPath(new URL(`../fixtures/media/film.${name}`, import.meta.url));
  const files = (kind: string) => new RegExp(`:\\d+/(images|files)/[^?]+\\.(${kind})(\\?|$)`);

  await page
    .context()
    .route(files('jpg|png|webp|svg'), (route) => route.fulfill({ body: picture, contentType: 'image/svg+xml' }));
  await page.context().route(files('mp4'), (route) => route.fulfill({ path: film('webm'), contentType: 'video/webm' }));
  await page.context().route(files('vtt'), (route) => route.fulfill({ path: film('vtt'), contentType: 'text/vtt' }));
}

test('the check finds mistakes', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.load(pageOf(node('t', 'text', { content: '<p>Pale</p>' }, [], { textColor: { base: '#dddddd' } })));
  await page.goto(address(page));
  expect((await mistakes(page, '.com-bootcraft-page')).join()).toMatch(/^color-contrast/);
});

test('public pages have no mistakes that a program can find', async ({ administration, page }) => {
  test.setTimeout(300_000);
  await giveFiles(page);
  const editor = await administration.createPage(title);
  const visitor = await page.context().newPage();
  await visitor.emulateMedia({ reducedMotion: 'reduce' });

  for (const [name, content] of PAGES) {
    await editor.load(content.replaceAll('https://example.com/a.png', '/images/a.png'));

    for (const width of [1280, 320]) {
      await visitor.setViewportSize({ width, height: 900 });
      await visitor.goto(address(page));
      await check(visitor, '.com-bootcraft-page', `${name} at ${width} px`);
    }

    // At 320 px, nobody has to scroll in two directions (1.4.10).
    expect.soft(await visitor.evaluate(() => document.documentElement.scrollWidth), name).toBeLessThanOrEqual(320);

    // Everything can still be read with more space between lines, words and letters (1.4.12).
    await visitor.addStyleTag({
      content:
        '* { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important }' +
        'p { margin-bottom: 2em !important }',
    });
    const cut = await visitor.locator('.com-bootcraft-page').evaluate((root) =>
      [...root.querySelectorAll<HTMLElement>('*:not(video, .visually-hidden)')]
        .filter((item) => {
          const { overflowX, overflowY } = getComputedStyle(item);

          return (
            (overflowX === 'hidden' && item.scrollWidth > item.clientWidth + 1) ||
            (overflowY === 'hidden' && item.scrollHeight > item.clientHeight + 1)
          );
        })
        .map((item) => item.outerHTML.slice(0, 160)),
    );
    expect.soft(cut, `${name} with more space`).toEqual([]);
  }
});

test('what opens on public pages has no mistakes', async ({ administration, page }) => {
  await giveFiles(page);
  const editor = await administration.createPage(title);
  await editor.load(read('../fixtures/pages/interactive.json'));
  const url = address(page);
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto(url);

  for (const button of await page.locator('.accordion-button[aria-expanded="false"]').all()) {
    await button.click();
  }

  await expect(page.locator('.collapsing')).toHaveCount(0);
  await check(page, '.com-bootcraft-page', 'open accordions');

  for (const tab of await page.getByRole('tab').all()) {
    await tab.click();
    await check(page, '.com-bootcraft-page', `tab ${await tab.textContent()}`);
  }

  await page.locator('[data-bs-toggle="modal"]').first().click();
  await expect(page.getByRole('dialog')).toBeFocused();
  await check(page, '.modal.show', 'window');
});

test('the editor has no mistakes that a program can find', async ({ administration, page }) => {
  test.setTimeout(400_000);
  await giveFiles(page);
  const editor = await administration.createPage(title);
  const root = '#bootcraft-editor';
  await check(page, root, 'empty page');

  // Every element with its settings.
  for (const file of ['content', 'blocks', 'interactive', 'media', 'html']) {
    await editor.load(read(`../fixtures/pages/${file}.json`).replaceAll('https://example.com/a.png', '/images/a.png'));
    await page.getByRole('tab', { name: 'Layers' }).click();
    await check(page, root, `layers of ${file}`);
    const seen = new Set<string>();

    for (const layer of await editor.tree.getByRole('treeitem').all()) {
      const name = ((await layer.getAttribute('aria-label')) ?? (await layer.textContent()) ?? '').split(':')[0] ?? '';

      if (!seen.has(name) && (await layer.isVisible())) {
        seen.add(name);
        await layer.click({ position: { x: 60, y: 10 } });
        await check(page, `${root} .bootcraft-panel`, `settings of ${name} in ${file}`);
      }
    }
  }
});

test('the style settings and the windows of the editor have no mistakes', async ({ administration, page }) => {
  test.setTimeout(200_000);
  const editor = await administration.createPage(title);
  await editor.load(read('../fixtures/pages/styles.json'));
  await page.getByRole('tab', { name: 'Layers' }).click();
  await editor.tree
    .getByRole('treeitem')
    .first()
    .click({ position: { x: 60, y: 10 } });
  await editor.panel.getByRole('tab', { name: 'Style' }).click();

  for (const group of await editor.panel.locator('summary').all()) {
    if ((await group.evaluate((summary) => (summary.parentElement as HTMLDetailsElement).open)) === false) {
      await group.click();
    }
  }

  await check(page, '#bootcraft-editor', 'style settings');
  await editor.save();

  for (const name of ['Versions', 'Colours and fonts', 'Keyboard shortcuts']) {
    await page.getByRole('button', { name }).first().click();
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.waitForLoadState('networkidle');
    await check(page, 'dialog', name);
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toHaveCount(0);
  }

  await page.getByRole('tab', { name: 'Elements' }).click();
  await page.getByRole('button', { name: 'Saved sections and templates' }).click();
  await page.waitForLoadState('networkidle');
  await check(page, 'dialog', 'library');
});

test('the editor can be used with a zoom of 400 percent', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  // A window with 1280 x 1024 px.
  await page.setViewportSize({ width: 320, height: 256 });
  expect(await page.locator('#bootcraft-editor').evaluate((root) => root.scrollWidth)).toBeLessThanOrEqual(320);
  await editor.item('Heading').click();
  await editor.panel.getByLabel('Text', { exact: true }).fill('Large');
  await expect(editor.canvas.getByRole('heading')).toHaveText('Large');
  await editor.save();
});

test('high contrast shows what is selected', async ({ administration, browserName, page }) => {
  test.skip(browserName === 'webkit', 'Safari has no such mode');
  const editor = await administration.createPage(title);
  await editor.load(read('../fixtures/pages/interactive.json'));
  const url = address(page);
  const background = (item: Locator) => item.evaluate((element) => getComputedStyle(element).backgroundColor);
  await page.emulateMedia({ forcedColors: 'active' });
  await page.getByRole('tab', { name: 'Layers' }).click();
  const layers = editor.tree.locator('.bootcraft-layer');
  await layers.first().click();
  expect(await background(layers.first())).not.toBe(await background(layers.nth(1)));

  await page.goto(url);
  const tabs = page.getByRole('tab');
  expect(await background(tabs.first())).not.toBe(await background(tabs.nth(1)));
  expect(await background(page.locator('.progress-bar').first())).not.toBe(
    await background(page.locator('.progress').first()),
  );
});

test('our screens in the administration have no mistakes', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.close();
  const screens = {
    pages: '?option=com_bootcraft',
    settings: '?option=com_bootcraft&task=page.add',
    elements: '?option=com_bootcraft&view=elements',
    ai: '?option=com_bootcraft&view=ai',
  };

  for (const [name, query] of Object.entries(screens)) {
    await page.goto(`${ADMIN}${query}`);
    await check(page, '#content main', name);
  }
});
