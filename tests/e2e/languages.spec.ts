/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { Administration, expect, test } from './joomla';

/**
 * The texts of Bootcraft in German and Danish. tests/joomla/languages.php adds both languages to the site.
 */
const LANGUAGES = {
  'de-DE': {
    add: 'Überschrift hinzufügen',
    added: 'Überschrift hinzugefügt',
    build: 'Seiteninhalt bearbeiten',
    level: 'Ebene',
    pages: 'Bootcraft: Seiten',
    save: 'Speichern',
    saved: 'Gespeichert',
    search: 'uberschrift',
    style: 'Stil',
    outer: 'Außenabstand',
  },
  'da-DK': {
    add: 'Tilføj Overskrift',
    added: 'Overskrift tilføjet',
    build: 'Rediger sidens indhold',
    level: 'Niveau',
    pages: 'Bootcraft: Sider',
    save: 'Gem',
    saved: 'Gemt',
    search: 'overskrift',
    style: 'Stil',
    outer: 'Ydre afstand',
  },
};

for (const [language, words] of Object.entries(LANGUAGES)) {
  test(`the page list and the editor in ${language}`, async ({ administration, browser, browserName, baseURL }) => {
    // The page is made in English, because the texts of Joomla on the way are not translated.
    const title = `Language ${language} (${browserName}, ${Date.now()})`;
    await (await administration.createPage(title)).close();

    const context = await browser.newContext({ baseURL: baseURL ?? '', viewport: { width: 1600, height: 900 } });
    const page = await context.newPage();
    await new Administration(page).logIn(page, language);
    await page.goto(`/administrator/index.php?option=com_bootcraft&filter[search]=${encodeURIComponent(title)}`);
    await expect(page.getByRole('heading', { name: words.pages })).toBeVisible();
    await expect(page.locator('html')).toHaveAttribute('lang', language.toLowerCase());

    await page.getByRole('link', { name: title, exact: true }).click();
    await new Administration(page).press(page.getByRole('button', { name: words.build }));
    await expect(page.locator('#bootcraft-editor.bootcraft')).toBeAttached();
    await expect(page.locator('#bootcraft-editor')).not.toHaveAttribute('inert');
    const panel = page.locator('.bootcraft-panel');

    // Without the dots of "Überschrift", too.
    await page.getByRole('searchbox').fill(words.search);
    await page.getByRole('button', { name: words.add, exact: true }).click();
    await expect(page.locator('.bootcraft-message')).toHaveText(words.added);
    await expect(panel.getByLabel(words.level, { exact: true })).toBeVisible();
    await panel.getByRole('tab', { name: words.style, exact: true }).click();
    await panel.locator('summary:visible').first().click();
    await expect(panel.getByRole('group', { name: words.outer })).toBeVisible();

    // No text is wider than its place, and none is only a key.
    for (const tab of await page.getByRole('tab').all()) {
      await tab.click();
      const root = page.locator('#bootcraft-editor');
      expect(await root.evaluate((element) => element.textContent)).not.toContain('COM_BOOTCRAFT');
      expect(
        await root.evaluate((element) =>
          [...element.querySelectorAll<HTMLElement>('button, label, h2, h3, summary, legend')]
            .filter((item) => item.offsetParent !== null && item.scrollWidth > item.clientWidth + 1)
            .map((item) => item.textContent),
        ),
      ).toEqual([]);
    }

    await page.getByRole('button', { name: words.save, exact: true }).click();
    await expect(page.locator('.bootcraft-status')).toHaveText(words.saved);
    await context.close();
  });
}
