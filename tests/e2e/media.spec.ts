/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Page } from '@playwright/test';
import type { Editor, StoredNode } from './joomla';
import { expect, looks, test } from './joomla';

/**
 * Images, galleries, videos and background images. The pictures belong to every new Joomla site. install-cycle.sh copies
 * film.webm and film.vtt from tests/fixtures/media into its folder "images".
 */
let title = '';

test.beforeEach(({ browserName }, { title: name }) => {
  title = `${name} (${browserName}, ${Date.now()})`;
});

const PICTURES = 'images/sampledata/cassiopeia';
const picture = (n: number) => ({ src: `${PICTURES}/nasa${n}-400.jpg`, width: 400, height: 400 });

const node = (type: string, props: object, children: object[] = [], styles?: object, id = type) => ({
  id,
  type,
  version: 1,
  props,
  ...(styles === undefined ? {} : { styles }),
  children,
});
const pageOf = (...children: object[]) =>
  JSON.stringify({ schemaVersion: 2, root: [node('section', {}, children, undefined, 's1')] });
const idOf = (page: Page) => new URL(page.url()).searchParams.get('id');
const visit = (page: Page) => page.goto(`/index.php?option=com_bootcraft&view=page&id=${idOf(page)}`);

/** Chooses a file in Joomla's media manager, in the dialog that is open. */
async function choose(page: Page, folders: string[], file: string): Promise<void> {
  const dialog = page.getByRole('dialog');
  const manager = dialog.frameLocator('iframe');

  for (const folder of folders) {
    await manager
      .locator('.media-browser-item-directory')
      .filter({ hasText: new RegExp(`^\\s*${folder}\\s*$`) })
      .first()
      .dblclick();
  }

  await manager.locator('.media-browser-image, .media-browser-item').filter({ hasText: file }).first().click();
  await dialog.getByRole('button', { name: 'Use this file' }).click();
  await expect(dialog).toHaveCount(0);
}

/** Waits until all pictures are there, also those that load late. */
async function loadPictures(page: Page): Promise<number[]> {
  const pictures = page.locator('.com-bootcraft-page img');

  for (const one of await pictures.all()) {
    await one.scrollIntoViewIfNeeded();
    await expect(one).toHaveJSProperty('complete', true);
  }

  return pictures.evaluateAll((all) => (all as HTMLImageElement[]).map(({ naturalWidth }) => naturalWidth));
}

test('an image from the media manager reaches the public page', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.item('Image').click();
  await expect(editor.canvas.getByText('Image: nothing to show yet')).toBeVisible();

  await editor.panel.getByRole('button', { name: 'Choose image' }).click();
  await choose(page, ['sampledata', 'cassiopeia'], 'nasa1-1200.jpg');
  await expect(editor.canvas.locator('figure img')).toHaveJSProperty('naturalWidth', 1200);
  await expect(editor.panel.locator('.bootcraft-thumbnail').first()).toHaveJSProperty('naturalWidth', 1200);
  await editor.panel.getByLabel('Alternative text').fill('The earth from above');
  await editor.panel.getByLabel('Caption').fill('Our planet');

  const stored = await editor.save();
  const [image] = stored.root[0]?.children as [StoredNode];
  expect(image.props).toMatchObject({
    image: { src: `${PICTURES}/nasa1-1200.jpg`, width: 1200 },
    alt: 'The earth from above',
  });

  // One step back takes the picture away again, not only its size.
  await page.reload();
  await editor.isReady();
  await expect(editor.canvas.locator('figure img')).toHaveJSProperty('naturalWidth', 1200);

  // A menu item gives the page an address with a folder, where "images/…" alone would lead nowhere.
  await editor.close();
  await administration.createMenuItem(title, title);
  await page.goto('/');
  await page.getByRole('link', { name: title }).click();
  await expect(page.getByRole('img', { name: 'The earth from above' })).toBeVisible();
  expect(await loadPictures(page)).toEqual([1200]);
  await expect(page.locator('figcaption')).toHaveText('Our planet');
});

test('the same look in the preview and on the public page at every screen size', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  const images = [1, 2, 3].map((n) => ({ image: picture(n), alt: `Picture ${n}`, caption: n === 1 ? 'First' : '' }));
  await editor.load(
    pageOf(
      node(
        'image',
        {
          image: { src: `${PICTURES}/nasa1-1200.jpg`, width: 1200, height: 1200 },
          caption: 'A caption that is a good deal longer than the picture is wide, so that it needs several lines',
          align: { base: 'center', lg: 'end' },
          width: { base: 100, md: 30 },
          ratio: '16x9',
          priority: true,
        },
        [],
        { borderRadius: { base: 20 }, borderTop: { base: 3 }, marginBottom: { md: 40 } },
      ),
      node('image', { image: picture(2), stretch: true }, [], undefined, 'i2'),
      node('gallery', { images, columns: { base: 1, sm: 2, lg: 3 }, gap: { base: 'small' }, rounded: true }),
      node('gallery', { images, enlarge: false, ratio: 'original' }, [], undefined, 'g2'),
      node('video', { file: { src: 'images/film.webm' }, captions: { src: 'images/film.vtt' }, caption: 'A film' }),
      node(
        'video',
        { source: 'external', embed: 'youtube:M7lc1UVf-VE', title: 'Talk', poster: picture(4) },
        [],
        {
          borderRadius: { base: 12 },
        },
        'v2',
      ),
    ),
  );
  const visitor = await page.context().newPage();
  await visitor.goto(`/index.php?option=com_bootcraft&view=page&id=${idOf(page)}&tmpl=component`);

  for (const [device, width] of [
    ['phone', 375],
    ['largePhone', 576],
    ['tablet', 768],
    ['laptop', 992],
    ['desktop', 1280],
    ['wide', 1400],
  ] as const) {
    await editor.preview(device);
    await visitor.setViewportSize({ width, height: 900 });
    await loadPictures(visitor);
    const shown = editor.canvas.locator('[data-gjs-type="wrapper"]');

    await expect(async () => {
      const [inEditor, onPage] = await Promise.all([looks(shown), looks(visitor.locator('.com-bootcraft-page'))]);
      expect(inEditor.length).toBe(onPage.length);
      expect(inEditor.map(({ look }) => look)).toEqual(onPage.map(({ look }) => look));
      inEditor.forEach(({ box }, i) =>
        box.forEach((value, side) => expect(Math.abs(value - (onPage[i]?.box[side] as number))).toBeLessThan(1.5)),
      );
    }, `at ${width} px`).toPass({ timeout: 20_000 });
  }

  // Nothing is wider than the screen.
  await visitor.setViewportSize({ width: 320, height: 800 });
  expect(await visitor.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
});

test('a gallery is made in the editor and enlarged with the keyboard', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.item('Gallery').click();

  for (const n of [1, 2, 3]) {
    await editor.panel.getByRole('button', { name: 'Add Image' }).click();
    const entry = editor.panel.locator('.bootcraft-item').last();
    await entry.getByRole('button', { name: 'Choose image' }).click();
    // The media manager remembers its folder.
    await choose(page, n === 1 ? ['sampledata', 'cassiopeia'] : [], `nasa${n}-400.jpg`);
    await entry.getByLabel('Alternative text').fill(`Picture ${n}`);
  }

  await expect(editor.canvas.locator('.bootcraft-gallery img')).toHaveCount(3);
  await editor.panel.locator('.bootcraft-item').last().getByLabel('Caption').fill('The last one');
  await editor.save();
  await visit(page);
  await loadPictures(page);

  const second = page.getByRole('link', { name: 'Picture 2 Enlarge image' });
  await second.focus();
  await page.keyboard.press('Enter');
  const large = page.getByRole('dialog');
  await expect(large).toHaveAccessibleName('Picture 2');
  await expect(large.getByRole('img')).toHaveAttribute('alt', 'Picture 2');
  await expect(large.getByRole('img')).toHaveJSProperty('naturalWidth', 400);
  await expect(large.getByText('2 / 3')).toBeVisible();

  await page.keyboard.press('ArrowRight');
  await expect(large.getByRole('img')).toHaveAttribute('alt', 'Picture 3');
  await expect(large.getByText('The last one')).toBeVisible();
  await large.getByRole('button', { name: 'Next image' }).click();
  await expect(large.getByRole('img')).toHaveAttribute('alt', 'Picture 1');
  await page.keyboard.press('ArrowLeft');
  await expect(large.getByText('3 / 3')).toBeVisible();

  // The browser keeps the focus inside.
  for (let i = 0; i < 6; i++) {
    await page.keyboard.press('Tab');
    expect(await page.evaluate(() => document.activeElement?.closest('main, header, footer, nav') ?? null)).toBeNull();
  }

  await page.keyboard.press('Escape');
  await expect(large).toHaveCount(0);
  await expect(second).toBeFocused();

  await second.click();
  await large.getByRole('button', { name: 'Close' }).click();
  await expect(large).toHaveCount(0);
});

test('a video from the website plays, and has captions', async ({ administration, browserName, page }) => {
  const editor = await administration.createPage(title);
  await editor.item('Video').click();
  await editor.panel.getByLabel('Address of the file').first().fill('images/film.webm');
  await editor.panel.getByLabel('Address of the file').nth(1).fill('images/film.vtt');
  await editor.panel.getByLabel('Title', { exact: true }).fill('A box');
  await editor.save();
  await visit(page);

  const video = page.locator('video');
  await expect(video).toHaveAttribute('aria-label', 'A box');
  await expect(video).toHaveJSProperty('videoWidth', 160);
  await expect(video).toHaveJSProperty('paused', true);

  // In Safari, the settings of the device decide whether captions are on. Visitors can choose them in the video.
  if (browserName === 'webkit') {
    await video.evaluate((element: HTMLVideoElement) => ((element.textTracks[0] as TextTrack).mode = 'showing'));
  }

  expect(await video.evaluate((element: HTMLVideoElement) => element.textTracks[0]?.mode)).toBe('showing');
  await video.evaluate((element: HTMLVideoElement) => element.play());
  await expect(video).toHaveJSProperty('ended', true);
  expect(await video.evaluate((element: HTMLVideoElement) => element.textTracks[0]?.cues?.length)).toBe(1);
});

test('videos from other companies load nothing before the visitor agrees', async ({
  administration,
  page,
  context,
  trouble,
}) => {
  const player = '<!doctype html><title>Player</title><p>The player</p>';
  await context.route(/youtube|vimeo/, (route) => route.fulfill({ contentType: 'text/html', body: player }));

  const editor = await administration.createPage(title);
  await editor.item('Video').click();
  await editor.panel.getByRole('radio', { name: 'YouTube or Vimeo' }).check();
  await editor.panel.getByLabel('Address of the video').fill('https://youtu.be/M7lc1UVf-VE?si=x');
  await editor.panel.getByLabel('Title', { exact: true }).fill('A talk');
  await expect(editor.canvas.getByRole('button', { name: 'Load video' })).toBeVisible();
  const stored = await editor.save();
  expect(stored.root[0]?.children[0]?.props.embed).toBe('youtube:M7lc1UVf-VE');
  await visit(page);
  await page.waitForLoadState('networkidle');

  // "trouble" holds every request to another server.
  expect(trouble).toEqual([]);
  await expect(page.locator('iframe')).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Watch it there' })).toHaveAttribute(
    'href',
    'https://www.youtube.com/watch?v=M7lc1UVf-VE',
  );

  await page.getByRole('button', { name: 'Load video' }).focus();
  await page.keyboard.press('Enter');
  const frame = page.locator('iframe[title="A talk"]');
  await expect(frame).toHaveAttribute('src', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?autoplay=1&rel=0');
  await expect(frame).toBeFocused();
  await expect(page.frameLocator('iframe[title="A talk"]').getByText('The player')).toBeVisible();
  expect(trouble).toHaveLength(1);
  expect(trouble[0]).toContain('https://www.youtube-nocookie.com/embed/');
  trouble.length = 0;
});

test('a background image is chosen under "Style"', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.load(pageOf(node('heading', { text: 'On a picture' }, [], { paddingTop: { base: 100 } })));
  await openBackground(editor);
  const setting = editor.panel.locator('[data-setting="style-backgroundImage"]');
  await setting.getByRole('button', { name: 'Choose image' }).click();
  await choose(page, ['sampledata', 'cassiopeia'], 'nasa3-1200.jpg');

  const address = await page.evaluate(
    (path) => new URL(`/${path}`, location.origin).href,
    `${PICTURES}/nasa3-1200.jpg`,
  );
  await expect(editor.canvas.locator('h2')).toHaveCSS('background-image', `url("${address}")`);
  await editor.panel.locator('[data-setting="style-backgroundPosition"] select').selectOption('Top left');
  const stored = await editor.save();
  expect(stored.root[0]?.children[0]?.styles).toMatchObject({
    backgroundImage: { base: `${PICTURES}/nasa3-1200.jpg` },
    backgroundPosition: { base: 'top-left' },
  });

  await visit(page);
  const heading = page.locator('.com-bootcraft-page h2');
  await expect(heading).toHaveCSS('background-image', `url("${address}")`);
  await expect(heading).toHaveCSS('background-size', 'cover');
  await expect(heading).toHaveCSS('background-position', '0% 0%');
  expect((await page.request.get(address)).ok()).toBe(true);
});

async function openBackground(editor: Editor): Promise<void> {
  await editor.canvas.locator('h2').click();
  await editor.panel.getByRole('tab', { name: 'Style' }).click();
  await editor.panel.locator('details.bootcraft-group summary', { hasText: 'Background' }).click();
}

test('pages without these elements do not load their files', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.load(pageOf(node('heading', { text: 'Only text' })));
  const loaded: string[] = [];
  page.on('request', (request) => loaded.push(request.url()));
  await visit(page);
  await expect(page.getByRole('heading', { name: 'Only text' })).toBeVisible();
  expect(loaded.filter((url) => url.includes('/media/com_bootcraft/'))).toEqual([]);
});
