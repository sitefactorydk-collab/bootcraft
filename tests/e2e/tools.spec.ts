/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Browser, Locator, Page } from '@playwright/test';
import type { Administration } from './joomla';
import { Editor, expect, mistakes, outlineOf, test } from './joomla';
import { closePart, createMenu, createPart, outside, PART, removeParts, run } from './parts';

/**
 * Search, login and the language switcher in a header, a header that stays at the top, and the real page around a
 * header or footer in the editor. In Cassiopeia, and in a template that has nothing but our positions.
 */
const ADMIN = '/administrator/index.php';
const PASSWORD = process.env.BOOTCRAFT_PASSWORD ?? 'Local-test-12345';

const TEMPLATES = [
  { name: 'Cassiopeia', header: 'topbar', footer: 'footer' },
  { name: 'partstest', header: 'bootcraft-header', footer: 'bootcraft-footer' },
];

const node = (id: string, type: string, props: object = {}, children: object[] = [], styles = {}) => ({
  id,
  type,
  version: 1,
  props,
  styles,
  children,
});

/** Elements beside each other, as in most headers. */
const headerOf = (...elements: object[]) =>
  JSON.stringify({
    schemaVersion: 2,
    root: [
      node('s', 'section', {}, [
        node(
          'r',
          'row',
          { verticalAlign: { base: 'center' }, horizontalAlign: { base: 'between' } },
          elements.map((element, i) => node(`c${i}`, 'column', { span: { base: 'auto' } }, [element])),
        ),
      ]),
    ],
  });

/** The address of a page in this template. Cassiopeia is the template of the website. */
async function inTemplate(page: Page, name: string): Promise<(address: string) => string> {
  if (name === 'Cassiopeia') {
    return (address) => address;
  }

  await page.goto(`${ADMIN}?option=com_templates&view=styles&client_id=0`);
  const link = page
    .getByRole('row')
    .filter({ hasText: new RegExp(name, 'i') })
    .locator('a[href*="style.edit"]');
  const id = /[?&]id=(\d+)/.exec((await link.getAttribute('href')) ?? '')?.[1] ?? '';
  expect(id).not.toBe('');

  return (address) => address.replace(/(#|$)/, `${address.includes('?') ? '&' : '?'}templateStyle=${id}$1`);
}

async function visit(browser: Browser, address: string, width = 1280, height = 800): Promise<Page> {
  const page = await (await browser.newContext({ viewport: { width, height } })).newPage();
  await page.goto(address);

  return page;
}

async function makeHeader(
  administration: Administration,
  content: string,
  choices: Record<string, string>,
): Promise<Editor> {
  const editor = await createPart(administration, 'Header', choices);
  await editor.load(content);

  return editor;
}

/** Top and bottom inside the window. */
const edges = (locator: Locator) =>
  locator.evaluate((element) => {
    const { top, bottom } = element.getBoundingClientRect();

    return { top: Math.round(top), bottom: Math.round(bottom) };
  });

test.afterEach(async ({ administration }) => removeParts(administration));

for (const { name, header: position } of TEMPLATES) {
  test(`search and login in a header of ${name}`, async ({ administration, browser, page }) => {
    test.setTimeout(240_000);
    const editor = await makeHeader(
      administration,
      headerOf(node('q', 'search'), node('u', 'login', { align: 'end' })),
      { position },
    );
    await expect(editor.canvas.locator('.bootcraft-search input[type="search"]')).toBeVisible();
    await expect(editor.canvas.getByText('Log in', { exact: true }).first()).toBeVisible();
    await closePart(page);

    const to = await inTemplate(page, name);
    const visitor = await visit(browser, to('/'));
    const { keyboard } = visitor;
    const part = visitor.locator(PART);
    const open = part.getByRole('button', { name: 'Log in' }).first();
    const user = part.getByRole('textbox', { name: 'Username' });
    const secret = part.getByLabel('Password', { exact: true });
    await expect(part.getByRole('search', { name: 'Search' })).toBeVisible();
    await expect(user).toBeHidden();
    expect(await mistakes(visitor, PART)).toEqual([]);

    // Login, only with the keyboard.
    await open.focus();
    await keyboard.press('Enter');
    await expect(open).toHaveAttribute('aria-expanded', 'true');
    await expect(user).toBeVisible();
    expect(await mistakes(visitor, PART)).toEqual([]);
    await keyboard.press('Tab');
    await expect(user).toBeFocused();
    await keyboard.press('Escape');
    await expect(user).toBeHidden();
    await expect(open).toBeFocused();
    await keyboard.press('Space');
    await user.focus();
    await keyboard.type('admin');
    await keyboard.press('Tab');
    await expect(secret).toBeFocused();
    await keyboard.type(PASSWORD);
    await keyboard.press('Enter');
    const leave = part.getByRole('button', { name: 'Log out' });
    await expect(leave).toBeVisible();
    await expect(open).toBeHidden();
    expect(await mistakes(visitor, PART)).toEqual([]);
    await leave.focus();
    await keyboard.press('Enter');
    await expect(open).toBeVisible();

    // On a phone, and on a page that is enlarged to 400 percent.
    await visitor.goto(to('/'));

    for (const width of [375, 320]) {
      await visitor.setViewportSize({ width, height: 700 });
      await open.click();
      await expect(secret).toBeVisible();
      await part.getByRole('link', { name: 'Forgot your password?' }).click({ trial: true });
      expect(await outside(visitor, part.locator('.bootcraft-menu-panel')), `login at ${width} px`).toEqual({
        tooWide: 0,
        outside: 0,
      });
      expect(await outside(visitor, part.getByRole('search')), `search at ${width} px`).toEqual({
        tooWide: 0,
        outside: 0,
      });
      expect(await mistakes(visitor, PART)).toEqual([]);
      await secret.focus();
      await keyboard.press('Escape');
      await expect(secret).toBeHidden();
    }

    // Search, also with the keyboard.
    await visitor.setViewportSize({ width: 1280, height: 800 });
    await part.getByRole('searchbox', { name: 'Search' }).focus();
    await keyboard.type('nothing has this');
    await keyboard.press('Enter');
    // Joomla's own field on the page with the results.
    const word = visitor.locator('.com-finder input[name="q"]');
    await expect(word).toHaveValue('nothing has this');
    await visitor.goto(to('/'));
    await part.getByRole('searchbox', { name: 'Search' }).fill('or this');
    await part.getByRole('button', { name: 'Search' }).click();
    await expect(word).toHaveValue('or this');
    await visitor.close();
  });

  test(`a header of ${name} stays at the top without covering anything`, async ({ administration, browser, page }) => {
    test.setTimeout(240_000);
    const menu = await createMenu(page, `${run}-${name[0]}`);
    await (
      await makeHeader(administration, headerOf(node('l', 'logo'), node('m', 'menu', { menu })), {
        position,
        sticky: name === 'Cassiopeia' ? 'always' : 'large',
      })
    ).isReady();
    await closePart(page);

    // A long page with links from one place to another.
    const places = Array.from(
      { length: 40 },
      (_, i) => `<p><a id="p${i}" href="#p${(i + 20) % 40}">Place ${i}</a></p>`,
    );
    const title = `Long ${Date.now()}`;
    const editor = await administration.createPage(title);
    const id = new URL(page.url()).searchParams.get('id');
    await editor.load(
      JSON.stringify({
        schemaVersion: 2,
        root: [
          node('s', 'section', {}, [
            node('h', 'html', {
              code: `<div style="display:grid;gap:60px">${places.join('')}</div>`,
              askFirst: false,
            }),
          ]),
        ],
      }),
    );
    await editor.close();

    const to = await inTemplate(page, name);
    const address = to(`/index.php?option=com_bootcraft&view=page&id=${id}`);
    const visitor = await visit(browser, address);
    const { keyboard } = visitor;
    const sticky = visitor.locator('.bootcraft-sticky');
    const content = visitor.locator('.bootcraft-sticky-content');
    const isBelow = async (place: number, what: string) =>
      expect(async () => {
        const target = await edges(visitor.locator(`#p${place}`));
        expect(target.top, what).toBeGreaterThanOrEqual((await edges(content)).bottom);
        expect(target.bottom, what).toBeLessThanOrEqual(visitor.viewportSize()?.height ?? 0);
      }).toPass({ timeout: 5_000 });

    await expect(content).toBeVisible();
    await expect(sticky).not.toHaveClass(/bootcraft-stuck/);
    // A font that arrives later would move everything.
    await visitor.evaluate(async () => void (await document.fonts.ready));
    const before = await edges(visitor.locator('#p5'));
    await visitor.evaluate(() => scrollTo({ top: 300, behavior: 'instant' }));
    await expect(sticky).toHaveClass(/bootcraft-stuck/);
    expect((await edges(content)).top).toBe(0);
    // Nothing has moved up into the place of the header.
    expect((await edges(visitor.locator('#p5'))).top).toBe(before.top - 300);
    expect(await mistakes(visitor, PART)).toEqual([]);

    // Links to a place on the page, also from another page.
    await visitor.locator('#p3').click();
    await isBelow(23, 'the target of a link');
    await visitor.goto('about:blank');
    await visitor.goto(`${address}#p30`);
    await isBelow(30, 'the target of the address');
    await expect(sticky).toHaveClass(/bootcraft-stuck/);

    // Backwards, what gets the focus comes from under the header. Safari only goes to links with the Tab key if its
    // user wants that, and screen readers set the focus themselves.
    const canTab = browser.browserType().name() !== 'webkit';
    await visitor.locator('#p30').focus();

    for (let place = 29; place > 14; place--) {
      if (canTab) {
        await keyboard.press('Shift+Tab');
      } else {
        await visitor.locator(`#p${place}`).evaluate((link) => link.focus());
      }

      await expect(visitor.locator(`#p${place}`)).toBeFocused();
      await isBelow(place, `the focus on place ${place}`);
    }

    // A part of it is under the header already, so the browser sees no reason to scroll.
    await visitor.locator('#p25').evaluate((link) => {
      scrollBy({ top: link.getBoundingClientRect().top - 10, behavior: 'instant' });
      link.focus({ preventScroll: true });
    });
    await isBelow(25, 'the focus under the header');

    // A long menu can be reached to its end in a low window.
    const services = visitor.locator(PART).getByRole('button', { name: 'Services' });

    if (name === 'Cassiopeia') {
      await visitor.setViewportSize({ width: 375, height: 400 });
      const button = visitor.locator(PART).getByRole('button', { name: 'Menu', exact: true });
      await expect(sticky).toHaveClass(/bootcraft-stuck/);
      await button.click();
      await services.click();
      await visitor.locator(PART).getByRole('button', { name: 'Hosting' }).click();
      const panel = visitor.locator(`${PART} .bootcraft-menu-panel`);
      expect((await edges(panel)).bottom).toBeLessThanOrEqual(400);
      const last = visitor.locator(PART).getByRole('link', { name: 'Contact' });
      await last.focus();
      await expect(last).toBeInViewport({ ratio: 1 });
      expect(await outside(visitor, panel)).toEqual({ tooWide: 0, outside: 0 });
      await keyboard.press('Escape');
    } else {
      await services.click();
      await visitor.locator(PART).getByRole('link', { name: 'Design' }).click({ trial: true });
      await keyboard.press('Escape');
      await visitor.setViewportSize({ width: 991, height: 800 });
      await expect(sticky).not.toHaveClass(/bootcraft-stuck/);
      await visitor.setViewportSize({ width: 1280, height: 800 });
      await expect(sticky).toHaveClass(/bootcraft-stuck/);
    }

    // On a screen that is enlarged so much that little is left for the page, it scrolls away.
    await visitor.setViewportSize({ width: 1280, height: 100 });
    await expect(sticky).not.toHaveClass(/bootcraft-stuck/);
    await expect(content).not.toBeInViewport();
    await visitor.close();
  });
}

test('the editor shows a header and a footer where visitors see them', async ({ administration, browser, page }) => {
  test.setTimeout(180_000);

  for (const [kind, around] of [
    ['Header', '.container-topbar'],
    ['Footer', 'footer.footer'],
  ] as const) {
    const editor = await createPart(administration, kind);
    const place = editor.canvas.locator(`${around} [data-bootcraft-place]`);
    await expect(place.locator('[data-gjs-type="wrapper"]')).toBeVisible();
    await expect(place).toBeInViewport();
    await expect(editor.canvas.locator('[inert] main')).toContainText('Home');

    // It is as usable as a page alone.
    const diag = async (when: string) => {
      const info = await place.evaluate((el) => {
        const d = el.ownerDocument;
        const r = (e: Element) => {
          const { x, y, width, height } = e.getBoundingClientRect();
          return [x, y, width, height].map(Math.round).join(',');
        };
        const out = [`scroll ${d.documentElement.scrollTop} ${d.documentElement.scrollHeight} ${d.defaultView?.innerWidth}x${d.defaultView?.innerHeight}`];
        for (let e: Element | null = el; e; e = e.parentElement) out.push(`${e.localName}.${e.className} ${r(e)}`);
        for (const e of d.body.children) out.push(`body> ${e.localName}#${e.id}.${e.className} ${r(e)}`);
        const logo = el.querySelector('.bootcraft-logo, p') as Element;
        const b = logo.getBoundingClientRect();
        let hit = d.elementFromPoint(b.x + b.width / 2, b.y + b.height * 0.9);
        const hits = [];
        for (; hit; hit = hit.parentElement) hits.push(`${hit.localName}.${hit.className}`);
        out.push(`logo ${r(logo)} hit ${hits.join(' < ')}`);
        return out.join(' | ');
      });
      console.log('DIAG2', kind, when, info);
      const shot = (await page.screenshot({ type: 'jpeg', quality: 25, clip: { x: 250, y: 48, width: 1020, height: 260 } })).toString('base64');
      for (let i = 0; i * 4000 < shot.length; i++) console.log(`SHOT ${when} ${String(i).padStart(3, '0')} ${shot.slice(i * 4000, i * 4000 + 4000)}`);
    };
    await diag('before');
    await editor.drag(editor.item('Button'), editor.canvas.locator('[inert] main'), { x: 0.5, y: 0.3 });
    await expect(editor.message).toContainText('Button was not added');
    await diag('between');
    await place.evaluate((el) => {
      const seen: string[] = [];
      (el.ownerDocument.defaultView as unknown as { seen: string[] }).seen = seen;
      for (const type of ['dragenter', 'dragover', 'drop', 'mousemove', 'mouseup'])
        el.ownerDocument.addEventListener(type, (e) => {
          const t = e.target as Element;
          const line = `${type} ${t.localName}.${t.className} ${(e as MouseEvent).clientX},${(e as MouseEvent).clientY}`;
          if (seen.at(-1) !== line) seen.push(line);
        }, true);
    });
    await editor.drag(editor.item('Button'), place.locator('p, .bootcraft-logo').first(), { x: 0.5, y: 0.9 });
    console.log('DIAG3', await editor.message.textContent(), await place.evaluate((el) => (el.ownerDocument.defaultView as unknown as { seen: string[] }).seen.slice(-25).join(' ; ')));
    await diag('after');
    await editor.panel.getByRole('textbox', { name: 'Label' }).fill('Book a table');
    await expect(place.getByText('Book a table')).toBeVisible();
    const { root } = await editor.save();
    expect(JSON.stringify(root.map(outlineOf))).toContain('"button"');
    expect(await mistakes(page, '#bootcraft-editor')).toEqual([]);

    for (const [device, width] of [
      ['desktop', 1280],
      ['phone', 375],
    ] as const) {
      await editor.preview(device);
      const visitor = await visit(browser, '/', width);
      const real = visitor.locator(`${around} ${PART}`);
      const boxOf = (locator: Locator) =>
        locator.evaluate((element) => {
          const { x, width, height } = element.getBoundingClientRect();

          return [x, width, height].map(Math.round);
        });
      await expect(async () => expect(await boxOf(place), `${kind}, ${device}`).toEqual(await boxOf(real))).toPass({
        timeout: 10_000,
      });
      await visitor.close();
    }

    await closePart(page);
  }
});

test('the editor says if the page has no such position', async ({ administration, page }) => {
  // Cassiopeia does not have it.
  const editor = await createPart(administration, 'Header', { position: 'bootcraft-header' });
  await expect(editor.message).toContainText('The page around this could not be shown');
  await expect(editor.canvas.locator('.bootcraft-logo')).toBeVisible();
  await closePart(page);
});

test('the language switcher @multilingual', async ({ administration, browser, page }) => {
  test.setTimeout(180_000);

  for (const { name, header: position } of TEMPLATES) {
    const editor = await makeHeader(administration, headerOf(node('l', 'logo'), node('g', 'languages')), { position });
    await expect(editor.canvas.locator('.bootcraft-languages')).toContainText('English');
    await closePart(page);

    const to = await inTemplate(page, name);
    const visitor = await visit(browser, to('/index.php/en/'));
    const { keyboard } = visitor;
    const nav = visitor.locator(PART).getByRole('navigation', { name: 'Language' });
    const button = nav.getByRole('button', { name: /English/ });
    const danish = nav.getByRole('link', { name: 'Dansk' });
    await expect(danish).toBeHidden();
    await button.focus();
    await keyboard.press('Enter');
    await expect(danish).toBeVisible();
    await expect(danish).toHaveAttribute('lang', 'da-DK');
    await expect(nav.locator('[aria-current="true"]')).toContainText('English');
    expect(await mistakes(visitor, PART)).toEqual([]);
    await danish.focus();
    await keyboard.press('Escape');
    await expect(danish).toBeHidden();
    await expect(button).toBeFocused();

    for (const width of [375, 320]) {
      await visitor.setViewportSize({ width, height: 700 });
      await button.click();
      await danish.click({ trial: true });
      expect(await outside(visitor, danish), `${name}, ${width} px`).toEqual({ tooWide: 0, outside: 0 });
      await keyboard.press('Escape');
    }

    await button.click();
    await danish.click();
    await expect(visitor.locator('html')).toHaveAttribute('lang', 'da-dk');

    // The link leads to the page as visitors get it, which is in Cassiopeia.
    if (name === 'Cassiopeia') {
      await expect(nav.getByRole('button', { name: 'Dansk' })).toBeVisible();
    }

    await visitor.close();
    await removeParts(administration);
  }
});
