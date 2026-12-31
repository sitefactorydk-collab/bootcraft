/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { expect, looks, test } from './joomla';

/** Accordion, tabs, carousel, modal, progress bar and counter. */
let title = '';

test.beforeEach(({ browserName }, { title: name }) => {
  title = `${name} (${browserName}, ${Date.now()})`;
});

const node = (id: string, type: string, props: object = {}, children: object[] = []) => ({
  id,
  type,
  version: 1,
  props,
  children,
});
const text = (id: string, content: string) => node(id, 'text', { content: `<p>${content}</p>` });
const link = (id: string, label: string) => node(id, 'button', { label, link: { url: '#top', newTab: false } });
const pageOf = (...children: object[]) =>
  JSON.stringify({ schemaVersion: 2, root: [node('s', 'section', {}, children)] });
const address = (page: Page) =>
  `/index.php?option=com_bootcraft&view=page&id=${new URL(page.url()).searchParams.get('id')}`;
/** The names of the scripts that the page has loaded. */
const scriptsOf = (page: Page) =>
  page.locator('script[src]').evaluateAll((all) =>
    (all as HTMLScriptElement[])
      .map(({ src }) => /\/(?:com_bootcraft|bootstrap)\/js\/([\w-]+?)(?:\.min)?\.js/.exec(src)?.[1])
      .filter((name) => name !== undefined)
      .sort(),
  );

const accordion = (props = {}) =>
  node('a', 'accordion', props, [
    node('a1', 'accordion-item', { title: 'First' }, [text('a2', 'Answer one'), link('a3', 'Inside one')]),
    node('a4', 'accordion-item', { title: 'Second' }, [text('a5', 'Answer two')]),
  ]);
const tabs = node('t', 'tabs', { name: 'Services' }, [
  node('t1', 'tab', { title: 'Repairs' }, [text('t2', 'We repair')]),
  node('t3', 'tab', { title: 'Hire' }, [text('t4', 'We lend')]),
  node('t5', 'tab', { title: 'Sale' }, [text('t6', 'We sell')]),
]);
const carousel = (props = {}) =>
  node('c', 'carousel', { name: 'Photos', ...props }, [
    node('c1', 'slide', { title: 'Summer' }, [text('c2', 'Slide of summer')]),
    node('c3', 'slide', { title: 'Autumn' }, [text('c4', 'Slide of autumn')]),
    node('c5', 'slide', { title: 'Winter' }, [text('c6', 'Slide of winter')]),
  ]);
const modal = node('m', 'modal', { label: 'Show details', title: 'All details' }, [
  text('m1', 'In the window'),
  link('m2', 'Last link'),
]);

test('the same look in the preview and on the public page at every screen size', async ({ administration, page }) => {
  // Otherwise, the number would still be counting.
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const editor = await administration.createPage(title);
  await editor.load(readFileSync(new URL('../fixtures/pages/interactive.json', import.meta.url), 'utf8'));
  const visitor = await page.context().newPage();
  await visitor.emulateMedia({ reducedMotion: 'reduce' });
  await visitor.goto(`${address(page)}&tmpl=component`);
  const shown = editor.canvas.locator('[data-gjs-type="wrapper"]');

  // What only the editor shows: notices, and the size of places without content.
  await editor.canvas.locator('body').evaluate((body) => {
    const style = body.ownerDocument.createElement('style');
    style.textContent =
      '[data-bootcraft-placeholder], [data-bootcraft-slot]::before { display: none !important }' +
      '[data-bootcraft-slot]:empty { min-height: 0 !important }';
    body.ownerDocument.head.append(style);
  });

  for (const [device, width] of [
    ['phone', 375],
    ['tablet', 768],
    ['desktop', 1280],
    ['wide', 1400],
  ] as const) {
    await editor.preview(device);
    await visitor.setViewportSize({ width, height: 900 });

    await expect(async () => {
      const [inEditor, onPage] = await Promise.all([looks(shown), looks(visitor.locator('.com-bootcraft-page'))]);
      const visible = inEditor.filter(({ look }) => !JSON.stringify(look).includes('nothing to show yet'));
      expect(visible.map(({ look }) => look)).toEqual(onPage.map(({ look }) => look));
      visible.forEach(({ box }, i) => {
        // What is hidden has no size, and its place means nothing.
        if ((onPage[i]?.box[2] ?? 0) > 0) {
          box.forEach((value, side) => expect(Math.abs(value - (onPage[i]?.box[side] as number))).toBeLessThan(1.5));
        }
      });
    }, `at ${width} px`).toPass({ timeout: 20_000 });
  }

  await visitor.setViewportSize({ width: 320, height: 800 });
  expect(await visitor.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
});

test('scripts are only loaded on pages that need them', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  const visitor = await page.context().newPage();
  const progress = node('p', 'progress', { label: 'Roof', value: 40 });

  for (const [content, scripts] of [
    [[text('x', 'Only text'), progress], []],
    [[accordion()], ['accordion', 'collapse']],
    [[tabs], ['tab']],
    [[carousel()], ['carousel', 'carousel']],
    [[modal], ['modal', 'modal']],
    [[node('n', 'counter', { number: '12' })], ['counter']],
  ] as const) {
    await editor.load(pageOf(...content));
    // Without the template, which loads scripts of Bootstrap for itself.
    await visitor.goto(`${address(page)}&tmpl=component`);
    expect(await scriptsOf(visitor)).toEqual(scripts);
  }

  await expect(visitor.locator('.com-bootcraft-page')).toBeVisible();
  // None of them runs in the preview.
  expect(await editor.canvas.locator('script[src]').count()).toBe(0);
});

test('an accordion opened in a hurry still has only one open item', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.load(pageOf(accordion({ onlyOne: true })));
  await page.goto(address(page));
  // The second one while the first one is still moving.
  await page.getByRole('button', { name: 'First' }).evaluate((first: HTMLElement) => {
    first.click();
    setTimeout(() => document.querySelectorAll<HTMLElement>('.accordion-button')[1]?.click(), 100);
  });

  await expect(page.getByText('Answer two')).toBeVisible();
  await expect(page.getByText('Answer one')).toBeHidden();
  await expect(page.getByRole('button', { name: 'First', expanded: false })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Second', expanded: true })).toBeVisible();
});

for (const reducedMotion of ['no-preference', 'reduce'] as const) {
  test(`accordion and tabs work by keyboard, motion: ${reducedMotion}`, async ({ administration, page }) => {
    const editor = await administration.createPage(title);
    await page.emulateMedia({ reducedMotion });
    await editor.load(pageOf(accordion({ onlyOne: true }), tabs));
    await page.goto(address(page));

    const first = page.getByRole('heading', { name: 'First' }).getByRole('button');
    const second = page.getByRole('button', { name: 'Second' });
    await expect(page.getByText('Answer one')).toBeHidden();
    await first.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'First', expanded: true })).toBeFocused();
    await expect(page.getByText('Answer one')).toBeVisible();
    // Only what is open can be reached with the keyboard.
    await expect(page.locator('.collapsing')).toHaveCount(0);
    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', { name: 'Inside one' })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(second).toBeFocused();
    await page.keyboard.press('Space');
    await expect(page.getByText('Answer two')).toBeVisible();
    await expect(page.getByText('Answer one')).toBeHidden();
    await expect(page.getByRole('button', { name: 'First', expanded: false })).toBeVisible();
    await page.keyboard.press('Space');
    await expect(page.getByText('Answer two')).toBeHidden();

    const list = page.getByRole('tablist', { name: 'Services' });
    await expect(list.getByRole('tab')).toHaveText(['Repairs', 'Hire', 'Sale']);
    await page.keyboard.press('Tab');
    await expect(list.getByRole('tab', { name: 'Repairs', selected: true })).toBeFocused();
    await page.keyboard.press('ArrowRight');
    await expect(list.getByRole('tab', { name: 'Hire', selected: true })).toBeFocused();
    await expect(page.getByRole('tabpanel', { name: 'Hire' })).toHaveText('We lend');
    await expect(page.getByRole('tabpanel')).toHaveCount(1);
    await page.keyboard.press('End');
    await expect(page.getByRole('tabpanel', { name: 'Sale' })).toBeVisible();
    await page.keyboard.press('ArrowRight');
    await expect(list.getByRole('tab', { name: 'Repairs', selected: true })).toBeFocused();
    // The list is one stop, and its panel the next.
    await page.keyboard.press('Tab');
    await expect(page.getByRole('tabpanel', { name: 'Repairs' })).toBeFocused();
  });

  test(`carousel and modal work by keyboard, motion: ${reducedMotion}`, async ({ administration, page }) => {
    const editor = await administration.createPage(title);
    await page.emulateMedia({ reducedMotion });
    await editor.load(pageOf(carousel(), modal));
    await page.goto(address(page));

    const slides = page.getByRole('group', { name: 'Photos' });
    await expect(slides.getByRole('group')).toHaveCount(1);
    await expect(slides.getByRole('group', { name: 'Summer' })).toHaveText('Slide of summer');
    await slides.getByRole('button', { name: 'Next slide' }).focus();
    await page.keyboard.press('Enter');
    await expect(slides.getByRole('group', { name: 'Autumn' })).toBeVisible();
    await expect(slides.getByRole('group')).toHaveCount(1);
    await expect(slides.getByRole('button', { name: 'Autumn' })).toHaveAttribute('aria-current', 'true');
    await expect(slides.getByRole('button', { name: 'Summer' })).not.toHaveAttribute('aria-current');
    await slides.getByRole('button', { name: 'Winter' }).press('Space');
    await expect(slides.getByRole('group', { name: 'Winter' })).toBeVisible();
    await expect(slides.locator('.carousel-item-start, .carousel-item-end')).toHaveCount(0);
    await slides.getByRole('button', { name: 'Previous slide' }).press('Enter');
    await expect(slides.getByRole('group', { name: 'Autumn' })).toBeVisible();

    const opener = page.getByRole('button', { name: 'Show details' });
    const dialog = page.getByRole('dialog', { name: 'All details' });
    await expect(page.getByText('In the window')).toBeHidden();
    await opener.focus();
    await page.keyboard.press('Enter');
    await expect(dialog).toBeVisible();
    await expect(dialog).toHaveAttribute('aria-modal', 'true');
    await expect(page.locator('body > .modal')).toHaveCount(1);
    await expect(page.locator('.modal-backdrop')).toHaveCount(1);

    // Bootstrap takes the focus when the window has faded in.
    await expect(dialog).toBeFocused();

    // The focus goes around inside the window.
    const names: string[] = [];

    for (let i = 0; i < 6; i++) {
      await page.keyboard.press('Tab');
      expect(await dialog.evaluate((window) => window.contains(document.activeElement))).toBe(true);
      names.push(
        await page.evaluate(
          () => document.activeElement?.getAttribute('aria-label') ?? document.activeElement?.textContent ?? '',
        ),
      );
    }

    expect(names.slice(-4)).toEqual(expect.arrayContaining(['Close', 'Last link']));
    await page.keyboard.press('Shift+Tab');
    await page.keyboard.press('Shift+Tab');
    expect(await dialog.evaluate((window) => window.contains(document.activeElement))).toBe(true);
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(opener).toBeFocused();
    await expect(page.locator('.modal-backdrop')).toHaveCount(0);
    await expect(page.locator('body > span[tabindex]')).toHaveCount(0);

    // It also opens and closes a second time, and with the mouse.
    await opener.click();
    // Bootstrap does not close it while it is still opening.
    await expect(dialog).toBeFocused();
    await dialog.getByRole('button', { name: 'Close' }).click();
    await expect(dialog).toBeHidden();
  });
}

test('slides that move by themselves can be stopped, and do not start with reduced motion', async ({
  administration,
  page,
}) => {
  const editor = await administration.createPage(title);
  await editor.load(pageOf(carousel({ autoplay: true, seconds: 3 }), text('x', 'Something else')));
  const url = address(page);
  await page.goto(url);
  const slides = page.getByRole('group', { name: 'Photos' });
  const inner = slides.locator('.carousel-inner');
  const now = (name: string) => slides.getByRole('group', { name });
  await page.mouse.move(0, 0);

  await expect(inner).toHaveAttribute('aria-live', 'off');
  await expect(now('Autumn')).toBeVisible({ timeout: 6_000 });

  // They wait while the mouse is over them.
  await inner.hover();
  await expect(slides.locator('.carousel-item-start')).toHaveCount(0);
  const waiting = (await slides.getByRole('group').getAttribute('aria-label')) as string;
  await page.waitForTimeout(4_500);
  await expect(now(waiting)).toBeVisible();

  await slides.getByRole('button', { name: 'Stop moving slides' }).click();
  await page.mouse.move(0, 0);
  await expect(inner).toHaveAttribute('aria-live', 'polite');
  await page.waitForTimeout(4_500);
  await expect(now(waiting)).toBeVisible();
  await slides.getByRole('button', { name: 'Start moving slides' }).press('Enter');
  await expect(now(waiting)).toBeHidden({ timeout: 6_000 });

  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto(url);
  await expect(slides.getByRole('button', { name: 'Start moving slides' })).toBeVisible();
  await page.waitForTimeout(4_500);
  await expect(now('Summer')).toBeVisible();
});

test('a counter counts once, and screen readers always get the real number', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.load(
    pageOf(
      node('g', 'spacer', { height: { base: 500 } }),
      node('g2', 'spacer', { height: { base: 500 } }),
      node('g3', 'spacer', { height: { base: 500 } }),
      node('n', 'counter', { number: '1,250+', label: 'customers' }),
    ),
  );
  const url = address(page);
  await page.goto(url);
  const number = page.locator('.bootcraft-counter-number');
  await expect(number).toHaveText('1,250+');
  await number.evaluate((element) => {
    const seen: string[] = [];
    Object.assign(window, { seen });
    new MutationObserver(() => seen.push(element.innerHTML)).observe(element, {
      childList: true,
      subtree: true,
      characterData: true,
    });
  });
  await number.scrollIntoViewIfNeeded();
  await expect.poll(() => page.evaluate(() => (window as unknown as { seen: string[] }).seen.at(-1))).toBe('1,250+');
  const seen = await page.evaluate(() => (window as unknown as { seen: string[] }).seen);
  expect(seen.length).toBeGreaterThan(5);
  expect(seen.slice(0, -1).every((html) => html.startsWith('<span class="visually-hidden">1,250+</span>'))).toBe(true);

  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto(url);
  await number.scrollIntoViewIfNeeded();
  await page.waitForTimeout(300);
  expect(await number.innerHTML()).toBe('1,250+');
});

test('without JavaScript, all content can be read', async ({ administration, browser, page }) => {
  const editor = await administration.createPage(title);
  await editor.load(pageOf(accordion(), tabs, carousel(), modal, node('n', 'counter', { number: '1,250+' })));
  const context = await browser.newContext({ javaScriptEnabled: false });
  const visitor = await context.newPage();
  await visitor.goto(new URL(address(page), page.url()).href);

  for (const words of ['Answer two', 'We sell', 'Slide of winter', 'In the window', '1,250+']) {
    await expect(visitor.getByText(words)).toBeVisible();
  }

  await context.close();
});

test('the preview shows what is selected, and saves nothing of that', async ({ administration, page }) => {
  const editor = await administration.createPage(title);
  await editor.load(pageOf(accordion(), tabs, carousel(), modal));
  const { canvas, panel } = editor;
  const layer = (name: string) => editor.tree.getByRole('treeitem', { name, exact: false }).first();

  await expect(canvas.getByText('We lend')).toBeHidden();
  await canvas.getByRole('tab', { name: 'Hire' }).click();
  await expect(canvas.getByText('We lend')).toBeVisible();
  await expect(canvas.getByText('We repair')).toBeHidden();
  await expect(panel.getByRole('heading', { name: 'Tab', exact: true })).toBeVisible();
  await panel.getByLabel('Title').fill('Rent');
  await expect(canvas.getByRole('tab', { name: 'Rent' })).toBeVisible();

  // Text inside can be written directly on the page.
  await canvas.getByText('We lend').dblclick();
  await page.keyboard.press('ControlOrMeta+a');
  await page.keyboard.type('We rent out');
  await page.keyboard.press('Escape');

  await canvas.locator('.accordion-header', { hasText: 'Second' }).click();
  await expect(canvas.getByText('Answer two')).toBeVisible();
  await canvas.locator('.bootcraft-modal').click();
  await expect(canvas.getByText('In the window')).toBeVisible();
  await expect(canvas.getByText('Answer two')).toBeHidden();
  await canvas.getByText('In the window').click();
  await expect(panel.getByRole('heading', { name: 'Text', exact: true })).toBeVisible();
  await canvas.locator('[data-bootcraft-label="c5"]').click();
  await expect(canvas.getByText('Slide of winter')).toBeVisible();
  await expect(canvas.getByText('In the window')).toBeHidden();
  await page.getByRole('tab', { name: 'Layers' }).click();
  await expect(layer('Slide: Winter')).toHaveAttribute('aria-selected', 'true');

  const stored = await editor.save();
  const [first, second] = stored.root[0]?.children ?? [];
  expect(JSON.stringify(first)).toContain('"open":false');
  expect(second?.children.map(({ props }) => props.title)).toEqual(['Repairs', 'Rent', 'Sale']);
  expect(second?.children[1]?.children[0]?.props.content).toBe('<p>We rent out</p>');
  await page.reload();
  await editor.isReady();
  await expect(canvas.getByText('We repair')).toBeVisible();
});

test('every new element can be added, and content goes into its parts', async ({ administration, page }) => {
  const editor = await administration.createPage(title);

  for (const [name, selector] of [
    ['Accordion', '.accordion-item'],
    ['Tabs', '.tab-pane'],
    ['Carousel', '.carousel-item'],
    ['Modal', '.modal-body'],
    ['Progress bar', '.progress-bar'],
  ] as const) {
    await editor.item(name).click();
    await expect(editor.canvas.locator(selector).first()).toBeAttached();
    await page.keyboard.press('Escape');
  }

  await editor.canvas.getByRole('tab', { name: 'Tab 2' }).click();
  await editor.item('Heading').click();
  await editor.panel.getByRole('textbox', { name: 'Text' }).fill('In the second tab');
  await expect(editor.canvas.getByRole('heading', { name: 'In the second tab' })).toBeVisible();

  // Dropped onto the open panel.
  await editor.drag(editor.item('Text'), editor.canvas.locator('.tab-pane.active'), { x: 0.5, y: 0.5 });
  const stored = await editor.save();
  const tabsNode = stored.root.flatMap(({ children }) => children).find(({ type }) => type === 'tabs');
  expect(tabsNode?.children.map(({ children }) => children.map(({ type }) => type).sort())).toEqual([
    [],
    ['heading', 'text'],
  ]);
});
