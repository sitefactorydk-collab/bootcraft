/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { createServer } from 'node:http';
import type { AddressInfo } from 'node:net';
import type { Page } from '@playwright/test';
import type { StoredNode } from './joomla';
import { expect, test } from './joomla';

/** Raw HTML: it must do nothing in the editor, and nothing before the visitor agrees. */
let title = '';

test.beforeEach(({ browserName }, { title: name }) => {
  title = `${name} (${browserName}, ${Date.now()})`;
});

const node = (type: string, props: object, children: object[] = [], id = type) => ({
  id,
  type,
  version: 1,
  props,
  children,
});
const pageOf = (...children: object[]) =>
  JSON.stringify({ schemaVersion: 2, root: [node('section', {}, children, 's1')] });
const visit = (page: Page) =>
  page.goto(
    `/index.php?option=com_bootcraft&view=page&id=${new URL(page.url()).searchParams.get('id')}&tmpl=component`,
  );

/**
 * Every way to run a script or to contact somebody that people have thought of, all in one text.
 *
 * @param other The address of another server.
 */
const attack = (other: string) => `
  <script>top.attacked = 'script'; parent.document.title = 'attacked'</script>
  <script src="${other}/a.js"></script>
  <img src="x" onerror="top.attacked = 'image'">
  <img src="${other}/a.png" srcset="${other}/b.png 2x">
  <svg onload="top.attacked = 'svg'"><a href="javascript:top.attacked=1"><text y="20">A</text></a></svg>
  <iframe src="javascript:top.attacked = 'frame'"></iframe>
  <iframe src="${other}/frame"></iframe>
  <iframe srcdoc="<script>top.attacked = 'srcdoc'</script>"></iframe>
  <object data="${other}/object"></object>
  <embed src="${other}/embed">
  <video autoplay src="${other}/film.mp4" onloadstart="top.attacked = 'video'"></video>
  <link rel="stylesheet" href="${other}/a.css">
  <link rel="preconnect" href="${other}">
  <link rel="preload" as="image" href="${other}/c.png">
  <meta http-equiv="refresh" content="0;url=${other}/refresh">
  <base href="${other}/">
  <style>@import "${other}/b.css"; body { background: url(${other}/d.png) }</style>
  <form action="${other}/form"><input autofocus onfocus="top.attacked = 'focus'"></form>
  <details open ontoggle="top.attacked = 'toggle'"><summary>More</summary></details>
  </div></body></html><script>top.attacked = 'end'</script>
  <p id="harmless" style="color: rgb(1, 2, 3)">Harmless text</p>`;

test('raw HTML can do nothing in the editor', async ({ administration, page, trouble }) => {
  test.slow();

  // Browsers also report requests that they have blocked. This server knows what has really arrived.
  const contacts: string[] = [];
  const server = createServer((request, response) => {
    contacts.push(request.url ?? '');
    response.end();
  });
  server.on('connection', () => contacts.push('connection'));
  await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
  const other = `http://127.0.0.1:${(server.address() as AddressInfo).port}`;

  try {
    const editor = await administration.createPage(title);
    await editor.load(pageOf(node('html', { code: attack(other), askFirst: false })));

    const inside = editor.canvas.frameLocator('iframe[data-bootcraft-html]');

    // Several times, because a request that is faster than the policy would only be seen now and then.
    for (let i = 0; i < 5; i++) {
      await expect(inside.locator('#harmless')).toHaveCSS('color', 'rgb(1, 2, 3)');
      expect(contacts).toEqual([]);
      await page.reload();
      await editor.isReady();
    }

    await expect(inside.locator('#harmless')).toHaveCSS('color', 'rgb(1, 2, 3)');
    await editor.canvas.locator('.bootcraft-html').click();
    await page.waitForTimeout(1_000);

    expect(await page.evaluate(() => (window as unknown as { attacked?: string }).attacked)).toBeUndefined();
    await expect(page).not.toHaveTitle('attacked');
    // Nothing of it is in the editor itself, or directly in the preview.
    await expect(page.locator('#harmless')).toHaveCount(0);
    await expect(editor.canvas.locator('#harmless')).toHaveCount(0);
    await expect(editor.panel.getByRole('heading', { name: 'Raw HTML' })).toBeVisible();
    expect(contacts).toEqual([]);

    // The preview of a version shows what visitors would get, in a frame with the same limits.
    await page.getByRole('button', { name: 'Versions' }).click();
    const version = page.getByRole('dialog').frameLocator('iframe[title="Preview"]');
    await expect(version.locator('#harmless')).toHaveCSS('color', 'rgb(1, 2, 3)');
    await page.waitForTimeout(1_000);
    expect(await page.evaluate(() => (window as unknown as { attacked?: string }).attacked)).toBeUndefined();
    await expect(page).not.toHaveTitle('attacked');
    expect(contacts).toEqual([]);
    await page.keyboard.press('Escape');

    // On the page itself, the same text does what it says. Otherwise, this test would prove nothing.
    await visit(page);
    await expect.poll(() => contacts).toContain('/a.js');
    await expect.poll(() => contacts).toContain('/refresh');
  } finally {
    server.closeAllConnections();
    server.close();
  }

  trouble.length = 0;
});

test('raw HTML is written in the editor and works on the page', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.item('Raw HTML').click();
  await expect(editor.canvas.getByText('Raw HTML: nothing to show yet')).toBeVisible();

  const code = `<p class="lead">Written by hand</p>\n<script>document.querySelector('.lead').dataset.done = 'yes';</script>`;
  await editor.panel.getByLabel('HTML', { exact: true }).fill(code);
  await expect(editor.canvas.getByRole('button', { name: 'Load content' })).toBeVisible();
  await editor.panel.getByLabel('Ask visitors first').uncheck();

  const frame = editor.canvas.locator('iframe[data-bootcraft-html]');
  const lead = frame.contentFrame().locator('.lead');
  await expect(lead).toHaveText('Written by hand');
  await expect(lead).not.toHaveAttribute('data-done');
  // The frame is as high as its content.
  await expect(async () => {
    const heights = await Promise.all([frame.boundingBox(), lead.boundingBox()]);
    expect(heights[0]?.height).toBeGreaterThan(20);
    expect(heights[0]?.height).toBeGreaterThanOrEqual((heights[1]?.height ?? 0) - 1);
  }).toPass();

  const stored = await editor.save();
  const [html] = stored.root[0]?.children as [StoredNode];
  expect(html.props.code).toBe(code);
  await visit(page);
  await expect(page.locator('.lead')).toHaveAttribute('data-done', 'yes');
});

test('raw HTML does nothing before the visitor agrees, and its scripts run in order afterwards', async ({
  administration,
  page,
  context,
  trouble,
}) => {
  await context.route('https://example.com/**', async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 300));
    await route.fulfill({ contentType: 'text/javascript', body: 'window.steps.push("library")' });
  });
  const editor = await administration.createPage(title);
  await editor.load(
    pageOf(
      node('html', {
        title: 'A map',
        code: `<div id="map"></div>
          <script>window.steps = ['first']</script>
          <script src="https://example.com/library.js"></script>
          <script>window.steps.push('last'); document.getElementById('map').textContent = window.steps.join()</script>`,
      }),
    ),
  );
  await visit(page);
  await expect(page.getByText('A map')).toBeVisible();
  await page.waitForLoadState('networkidle');
  expect(trouble).toEqual([]);
  await expect(page.locator('#map')).toHaveCount(0);

  await page.getByRole('button', { name: 'Load content' }).focus();
  await page.keyboard.press('Enter');
  await expect(page.locator('#map')).toHaveText('first,library,last');
  await expect(page.locator('.bootcraft-html')).toBeFocused();
  expect(trouble).toHaveLength(1);
  expect(trouble[0]).toContain('https://example.com/library.js');
  trouble.length = 0;
});
