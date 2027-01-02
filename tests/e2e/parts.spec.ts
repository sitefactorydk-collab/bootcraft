/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { expect, mistakes, test } from './joomla';
import { closePart, createMenu, createPart, outside, PART, removeParts, run } from './parts';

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
    await closePart(page);

    const footer = await createPart(administration, 'Footer');
    await footer.save();
    await closePart(page);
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
    await removeParts(administration);
  }
});
