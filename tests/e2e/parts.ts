/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Locator, Page } from '@playwright/test';
import type { Administration } from './joomla';
import { Editor, expect } from './joomla';

/** Headers, footers and menus for the browser tests. */
const ADMIN = '/administrator/index.php';
const PARTS = `${ADMIN}?option=com_bootcraft&view=parts`;
export const PART = '.bootcraft-part';

/** The site may be used for more than one run. */
export const run = Date.now().toString(36);

/** Sends one of Joomla's own forms, as its button does. */
async function send(page: Page, url: string, task: string, fields: Record<string, string>): Promise<string> {
  const form = await (await page.request.get(`${ADMIN}?${url}`)).text();
  const token = /name="([0-9a-f]{32})" value="1"/.exec(form)?.[1] ?? '';
  const values = Object.fromEntries(Object.entries(fields).map(([name, value]) => [`jform[${name}]`, value]));
  const answer = await page.request.post(`${ADMIN}?${url}`, { form: { ...values, task, [token]: '1' } });

  return answer.text();
}

/**
 * A menu with entries below each other.
 *
 * @param id For a second one in the same run. Joomla allows 24 characters for the name of a menu.
 * @returns What Joomla calls it.
 */
export async function createMenu(page: Page, id = run): Promise<string> {
  const menu = `e2e-${id}`;

  // After the login, Joomla's dashboard loads more in the same session. It would overwrite what the forms below store
  // there, such as the type of a menu item.
  await page.waitForLoadState('networkidle');

  const title = `Menu ${id}`;
  const saved = await send(page, 'option=com_menus&view=menu&layout=edit&client_id=0&id=0', 'menu.save', {
    id: '0', menutype: menu, title, client_id: '0',
  }); // prettier-ignore
  expect(saved).toContain('Menu saved');

  // Joomla writes a notice into the log if an address has no query.
  const add = async (name: string, parent = '1') => {
    const url = `option=com_menus&view=item&layout=edit&client_id=0&id=0&menutype=${menu}`;
    // Joomla remembers the type that somebody has chosen in its window.
    await send(page, url, 'item.setType', { id: '0', type: btoa('{"id":0,"title":"url"}'), menutype: menu });
    const html = await send(page, url, 'item.apply', {
      id: '0', title: name, alias: `${name}-${id}`.toLowerCase().replace(/\W+/g, '-'), type: 'url', link: `?entry=${name}`,
      menutype: menu, parent_id: parent, published: '1', access: '1', language: '*', client_id: '0', browserNav: '0',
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

  return menu;
}

/**
 * Starts a header or footer with the button in the list, and opens it in the editor.
 *
 * @param choices The values of other fields in the form, such as the position.
 */
export async function createPart(
  administration: Administration,
  kind: 'Header' | 'Footer',
  choices: Record<string, string> = {},
): Promise<Editor> {
  const { page } = administration;
  await page.goto(PARTS);
  await page
    .getByRole('link', { name: `New ${kind}` })
    .first()
    .click();
  await expect(page.getByRole('heading', { name: `Bootcraft: New ${kind}` })).toBeVisible();
  await page.locator('#jform_title').fill(`${kind} ${run}`);
  await page.locator('#jform_published').selectOption('1');

  for (const [name, value] of Object.entries(choices)) {
    await page.locator(`#jform_${name}`).selectOption(value);
  }

  await administration.press(page.getByRole('button', { name: 'Edit content' }));
  await expect(page.getByRole('heading', { name: 'Header and footer editor' })).toBeVisible();
  const editor = new Editor(page);
  await editor.isReady();

  return editor;
}

export async function closePart(page: Page): Promise<void> {
  await page.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Bootcraft: Header and Footer' })).toBeVisible();
}

/** Other tests expect only their own layout on a page. */
export async function removeParts(administration: Administration): Promise<void> {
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
export async function outside(page: Page, locator: Locator): Promise<{ tooWide: number; outside: number }> {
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
