/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Locator, Page } from '@playwright/test';
import type { Administration } from './joomla';
import { Editor, expect, mistakes, test } from './joomla';

const ADMIN = '/administrator/index.php';
const PARTS = `${ADMIN}?option=com_bootcraft&view=parts`;
const PART = '.bootcraft-part';

/** The site may be used for more than one run. */
const run = Date.now().toString(36);
const MENU = `e2e-${run}`;

/** Sends one of Joomla's own forms, as its button does. */
async function send(page: Page, url: string, task: string, fields: Record<string, string>): Promise<string> {
  const form = await (await page.request.get(`${ADMIN}?${url}`)).text();
  const token = /name="([0-9a-f]{32})" value="1"/.exec(form)?.[1] ?? '';
  const values = Object.fromEntries(Object.entries(fields).map(([name, value]) => [`jform[${name}]`, value]));
  const answer = await page.request.post(`${ADMIN}?${url}`, { form: { ...values, task, [token]: '1' } });

  return answer.text();
}

/** A menu with entries below each other. */
async function createMenu(page: Page): Promise<void> {
  // After the login, Joomla's dashboard loads more in the same session. It would overwrite what the forms below store
  // there, such as the type of a menu item.
  await page.waitForLoadState('networkidle');

  const title = `Menu ${run}`;
  const saved = await send(page, 'option=com_menus&view=menu&layout=edit&client_id=0&id=0', 'menu.save', {
    id: '0', menutype: MENU, title, client_id: '0',
  }); // prettier-ignore
  expect(saved).toContain('Menu saved');

  // Joomla writes a notice into the log if an address has no query.
  const add = async (name: string, parent = '1') => {
    const url = `option=com_menus&view=item&layout=edit&client_id=0&id=0&menutype=${MENU}`;
    // Joomla remembers the type that somebody has chosen in its window.
    await send(page, url, 'item.setType', { id: '0', type: btoa('{"id":0,"title":"url"}'), menutype: MENU });
    const html = await send(page, url, 'item.apply', {
      id: '0', title: name, alias: `${name}-${run}`.toLowerCase().replace(/\W+/g, '-'), type: 'url', link: `?entry=${name}`,
      menutype: MENU, parent_id: parent, published: '1', access: '1', language: '*', client_id: '0', browserNav: '0',
      home: '0', component_id: '0',
    }); // prettier-ignore
    expect(html, name).toContain('Menu item saved');

    return /name="jform\[id\]"[^>]*value="(\d+)"/.exec(html)?.[1] ?? '';
  };

  await add('Start');
  const services = await add('Services');
  await add('Design', services);
  const hosting = await add('Hosting', services);
  await add('Small', hosting);
  await add('Contact');
}

/** Starts a header or footer with the button in the list, and opens it in the editor. */
async function createPart(administration: Administration, kind: 'Header' | 'Footer'): Promise<Editor> {
  const { page } = administration;
  await page.goto(PARTS);
  await page
    .getByRole('link', { name: `New ${kind}` })
    .first()
    .click();
  await expect(page.getByRole('heading', { name: `Bootcraft: New ${kind}` })).toBeVisible();
  await page.locator('#jform_title').fill(`${kind} ${run}`);
  await page.locator('#jform_published').selectOption('1');
  await administration.press(page.getByRole('button', { name: 'Edit content' }));
  await expect(page.getByRole('heading', { name: 'Header and footer editor' })).toBeVisible();
  const editor = new Editor(page);
  await editor.isReady();

  return editor;
}

async function close(page: Page): Promise<void> {
  await page.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Bootcraft: Header and Footer' })).toBeVisible();
}

/** Other tests expect only their own layout on a page. */
async function removeAll(administration: Administration): Promise<void> {
  const { page } = administration;
  await page.goto(PARTS);

  if ((await page.locator('#partList').count()) === 0) {
    return;
  }

  await page.locator('input[name="checkall-toggle"]').check();
  await administration.press(page.getByRole('button', { name: 'Actions' }));
  await page.getByRole('button', { name: 'Trash' }).click();
  await expect(page.getByText(/to the trash\./)).toBeVisible();
}

/** How far the page can be moved sideways, and whether all of this is inside the window. */
async function outside(page: Page, locator: Locator): Promise<{ tooWide: number; outside: number }> {
  const box = (await locator.boundingBox()) as { x: number; width: number };

  return page.evaluate(
    ({ x, width }) => {
      const { clientWidth, scrollWidth } = document.documentElement;

      return {
        tooWide: Math.max(0, scrollWidth - clientWidth),
        outside: Math.max(0, Math.round(-x), Math.round(x + width - clientWidth)),
      };
    },
    { x: box.x, width: box.width },
  );
}

test('a header with a menu and a footer, without code', async ({ administration, browser, page }) => {
  test.setTimeout(240_000);
  await createMenu(page);

  try {
    const editor = await createPart(administration, 'Header');
    const nav = editor.canvas.locator('.bootcraft-menu');
    // It begins with the logo and the main menu of the website.
    await expect(editor.canvas.locator('.bootcraft-logo')).toBeVisible();
    await expect(nav.getByText('Home', { exact: true })).toBeVisible();
    await nav.click({ position: { x: 2, y: 2 } });
    await editor.panel.getByLabel('Menu', { exact: true }).selectOption({ label: `Menu ${run}` });
    await expect(nav.getByText('Services', { exact: true })).toBeVisible();
    await expect(nav.getByText('Design', { exact: true })).toBeHidden();
    // The preview follows the size of the screen, too.
    await editor.preview('phone');
    await expect(nav.getByText('Services', { exact: true })).toBeHidden();
    await expect(nav.locator('.bootcraft-menu-button')).toBeVisible();
    await editor.preview('desktop');
    await editor.save();
    expect(await mistakes(page, '#bootcraft-editor')).toEqual([]);
    await close(page);

    const footer = await createPart(administration, 'Footer');
    await footer.save();
    await close(page);
    await expect(page.locator('#partList')).toContainText('On all pages');
    expect(await mistakes(page, '#adminForm')).toEqual([]);
    await page.getByRole('link', { name: `Header ${run}`, exact: true }).click();
    await expect(page.locator('#part-form')).toBeVisible();
    await page.locator('#jform_assignment').selectOption('selected');
    await expect(
      page.locator('joomla-field-fancy-select').filter({ has: page.locator('#jform_menu_items') }),
    ).toBeVisible();
    await page.locator('#jform_assignment').selectOption('all');
    expect(await mistakes(page, '#part-form')).toEqual([]);
    await administration.press(page.getByRole('button', { name: 'Close', exact: true }));

    const visitor = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
    await visitor.goto('/');
    const header = visitor.locator(`.container-topbar ${PART}`);
    const menu = header.getByRole('navigation', { name: 'Main menu' });
    const services = menu.getByRole('button', { name: 'Services' });
    await expect(visitor.locator(`footer.footer ${PART}`)).toBeVisible();

    // A menu that is not above the page must not cover one that is, for example that of a header on a short page.
    await expect(visitor.locator(`footer.footer ${PART} .bootcraft-menu-panel`)).toHaveCSS('z-index', 'auto');

    // With the mouse.
    await expect(menu.getByRole('button', { name: 'Menu', exact: true })).toBeHidden();
    await services.click();
    const design = menu.getByRole('link', { name: 'Design' });
    await expect(design).toBeVisible();
    // Nothing of the template lies above it.
    await design.click({ trial: true });
    expect(await outside(visitor, design)).toEqual({ tooWide: 0, outside: 0 });
    expect(await mistakes(visitor, `.container-topbar ${PART}`)).toEqual([]);
    await visitor.mouse.click(300, 600);
    await expect(design).toBeHidden();

    // With the keyboard. Safari only goes to links with the Tab key if its user wants that, so this starts at a button.
    const { keyboard } = visitor;
    await services.focus();
    await keyboard.press('Enter');
    await expect(services).toHaveAttribute('aria-expanded', 'true');
    const hosting = menu.getByRole('button', { name: 'Hosting' });
    await hosting.focus();
    await keyboard.press('Space');
    const small = menu.getByRole('link', { name: 'Small' });
    await expect(small).toBeVisible();
    await small.focus();
    await keyboard.press('Escape');
    await expect(small).toBeHidden();
    await expect(hosting).toBeFocused();
    await expect(design).toBeVisible();
    await keyboard.press('Escape');
    await expect(design).toBeHidden();
    await expect(services).toBeFocused();
    await keyboard.press('Enter');
    await expect(design).toBeVisible();
    await menu.getByRole('link', { name: 'Contact' }).focus();
    await expect(design).toBeHidden();

    // On a phone, and on a page that is enlarged to 400 percent.
    for (const width of [375, 320]) {
      await visitor.setViewportSize({ width, height: 700 });
      const button = menu.getByRole('button', { name: 'Menu', exact: true });
      await expect(menu.getByRole('link', { name: 'Contact' })).toBeHidden();
      await expect(button).toHaveAttribute('aria-expanded', 'false');
      await button.click();
      await expect(menu.getByRole('link', { name: 'Contact' })).toBeVisible();
      await services.click();
      await hosting.click();
      await small.click({ trial: true });
      const panel = menu.locator('.bootcraft-menu-panel');
      expect(await outside(visitor, panel), `${width} px`).toEqual({ tooWide: 0, outside: 0 });
      expect(await mistakes(visitor, `.container-topbar ${PART}`)).toEqual([]);
      await small.focus();
      await keyboard.press('Escape');
      await keyboard.press('Escape');
      await keyboard.press('Escape');
      await expect(panel).toBeHidden();
      await expect(button).toBeFocused();
    }

    expect(await mistakes(visitor, `footer.footer ${PART}`)).toEqual([]);
    await visitor.close();

    // Without JavaScript, everything is there.
    const plain = await (await browser.newContext({ javaScriptEnabled: false })).newPage();
    await plain.goto('/');
    await expect(plain.locator('.container-topbar').getByText('Small', { exact: true })).toBeVisible();
    await expect(plain.locator('.container-topbar .bootcraft-menu-button')).toBeHidden();
    await plain.close();
  } finally {
    await removeAll(administration);
  }
});
