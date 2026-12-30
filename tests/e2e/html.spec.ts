/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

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
    `/index.php?option=com_sfpagebuilder&view=page&id=${new URL(page.url()).searchParams.get('id')}&tmpl=component`,
  );

/** Every way to run a script or to contact somebody that people have thought of, all in one text. */
const ATTACK = `
  <script>top.attacked = 'script'; parent.document.title = 'attacked'</script>
  <script src="https://example.com/a.js"></script>
  <img src="x" onerror="top.attacked = 'image'">
  <img src="https://example.com/a.png" srcset="https://example.com/b.png 2x">
  <svg onload="top.attacked = 'svg'"><a href="javascript:top.attacked=1"><text y="20">A</text></a></svg>
  <iframe src="javascript:top.attacked = 'frame'"></iframe>
  <iframe src="https://example.com/frame"></iframe>
  <iframe srcdoc="<script>top.attacked = 'srcdoc'</script>"></iframe>
  <object data="https://example.com/object"></object>
  <embed src="https://example.com/embed">
  <video autoplay src="https://example.com/film.mp4" onloadstart="top.attacked = 'video'"></video>
  <link rel="stylesheet" href="https://example.com/a.css">
  <link rel="preconnect" href="https://example.com">
  <link rel="preload" as="image" href="https://example.com/c.png">
  <meta http-equiv="refresh" content="0;url=https://example.com/refresh">
  <base href="https://example.com/">
  <style>@import "https://example.com/b.css"; body { background: url(https://example.com/d.png) }</style>
  <form action="https://example.com/form"><input autofocus onfocus="top.attacked = 'focus'"></form>
  <details open ontoggle="top.attacked = 'toggle'"><summary>More</summary></details>
  </div></body></html><script>top.attacked = 'end'</script>
  <p id="harmless" style="color: rgb(1, 2, 3)">Harmless text</p>`;

test('raw HTML can do nothing in the editor', async ({ administration, page, trouble }) => {
  const editor = await administration.createPage(title);
  await editor.load(pageOf(node('html', { code: ATTACK, askFirst: false })));

  const inside = editor.canvas.frameLocator('iframe[data-sfpb-html]');
  await expect(inside.locator('#harmless')).toHaveCSS('color', 'rgb(1, 2, 3)');
  await editor.canvas.locator('.sfpb-html').click();
  await page.waitForTimeout(1_000);

  expect(await page.evaluate(() => (window as unknown as { attacked?: string }).attacked)).toBeUndefined();
  await expect(page).not.toHaveTitle('attacked');
  // Nothing of it is in the editor itself, or directly in the preview.
  await expect(page.locator('#harmless')).toHaveCount(0);
  await expect(editor.canvas.locator('#harmless')).toHaveCount(0);
  await expect(editor.panel.getByRole('heading', { name: 'Raw HTML' })).toBeVisible();

  // Browsers report what they have blocked. What must not be there is a request.
  expect(trouble.filter((line) => line.startsWith('request'))).toEqual([]);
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

  const frame = editor.canvas.locator('iframe[data-sfpb-html]');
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
  await expect(page.locator('.sfpb-html')).toBeFocused();
  expect(trouble).toHaveLength(1);
  expect(trouble[0]).toContain('https://example.com/library.js');
  trouble.length = 0;
});
