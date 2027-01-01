/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Page } from '@playwright/test';
import { Editor, expect, mistakes, test } from './joomla';

const ADMIN = '/administrator/index.php';
const MODULE = '.mod-bootcraft';

/** The site may be used for more than one run. */
const run = Date.now().toString(36);

/**
 * All positions of Cassiopeia, except those of its error pages, and where the module is then. tests/joomla/modules.php
 * compares the number with the template.
 */
const POSITIONS: Record<string, string> = {
  topbar: '.container-topbar > ',
  'below-top': '.container-below-top > ',
  menu: '.container-nav > ',
  search: '.container-search > ',
  banner: '.container-banner > ',
  'top-a': '.container-top-a > .top-a.card ',
  'top-b': '.container-top-b > .top-b.card ',
  'main-top': '.container-component > .main-top.card ',
  'main-bottom': '.container-component > .main-bottom.card ',
  breadcrumbs: '.container-component > ',
  'sidebar-left': '.container-sidebar-left > .sidebar-left.card ',
  'sidebar-right': '.container-sidebar-right > .sidebar-right.card ',
  'bottom-a': '.container-bottom-a > .bottom-a.card ',
  'bottom-b': '.container-bottom-b > .bottom-b.card ',
  footer: 'footer.footer > .grid-child > ',
  debug: 'body > ',
};

const element = (id: string, type: string, props: object, children: object[] = []) => ({
  id,
  type,
  version: 1,
  props,
  children,
});

/** Two columns with the largest gap, and something that could be too wide for a narrow place. */
const LAYOUT = JSON.stringify({
  schemaVersion: 2,
  root: [
    element('s1', 'section', {}, [
      element('h1', 'heading', { text: 'Opening hours this summer', level: 2 }),
      element('r1', 'row', { gap: { base: 'large' } }, [
        element('c1', 'column', { span: { base: 12, md: 6 } }, [
          element('t1', 'text', { content: '<p>We are open every day, and need more than one line to say so.</p>' }),
        ]),
        element('c2', 'column', { span: { base: 12, md: 6 } }, [
          element('b1', 'button', { label: 'Book a table', link: { url: 'index.php', newTab: false } }),
          element('a1', 'accordion', {}, [element('a2', 'accordion-item', { title: 'On holidays?', open: true })]),
        ]),
      ]),
    ]),
  ],
});

/** Starts a module in Joomla's form and opens it in the editor with the button there. */
async function createModule(page: Page, title: string, position: string): Promise<Editor> {
  await page.goto(`${ADMIN}?option=com_modules&view=select&client_id=0`);
  await page.getByRole('link', { name: 'Select module, Bootcraft' }).click();
  await page.locator('#jform_title').fill(title);
  // Joomla's list of positions starts some time after the form, and keeps this element.
  await page.locator('#jform_position').evaluate((select, value) => {
    (select as HTMLSelectElement).replaceChildren(new Option(value, value, true, true));
  }, position);
  await page.getByRole('button', { name: 'Edit with Bootcraft' }).click();
  await expect(page.getByRole('heading', { name: 'Module editor' })).toBeVisible();
  const editor = new Editor(page);
  await editor.isReady();

  return editor;
}

/** Where the large parts of the website are, and what is wrong with the module. */
async function measure(page: Page) {
  return page.evaluate((selector) => {
    const rect = (found: Element | null) => found?.getBoundingClientRect();
    const module = document.querySelector(selector) as HTMLElement;
    const around = rect(module.parentElement) as DOMRect;
    const width = document.documentElement.clientWidth;
    const inside = [...module.querySelectorAll('h2, p, a, .accordion')].map((item) => rect(item) as DOMRect);
    const parts = [...document.querySelectorAll('header.header, .site-grid > *, footer.footer')].map((part) => ({
      name: part.className,
      box: rect(part) as DOMRect,
    }));
    const overlaps = parts.flatMap(({ name, box }, i) =>
      parts
        .slice(i + 1)
        .filter(
          ({ box: other }) =>
            box.left < other.right - 1 &&
            other.left < box.right - 1 &&
            box.top < other.bottom - 1 &&
            other.top < box.bottom - 1,
        )
        .map((other) => `${name} / ${other.name}`),
    );
    const main = rect(document.querySelector('.container-component')) as DOMRect;

    return {
      // More than the window means that the page can be moved sideways.
      tooWide: Math.max(0, document.documentElement.scrollWidth - width),
      outside: inside.filter(({ left, right }) => left < around.left - 1 || right > around.right + 1).length,
      hidden: inside.filter((box) => box.width < 1 || box.height < 1).length,
      overlaps,
      main: [Math.round(main.left), Math.round(main.width)],
    };
  }, MODULE);
}

test('makes a module, and visitors see it', async ({ administration, browser, page }) => {
  void administration;
  const title = `Module ${run}`;
  const editor = await createModule(page, title, 'sidebar-right');
  await expect(page.getByRole('button', { name: 'Module settings' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'View page' })).toHaveCount(0);
  // Custom fields belong to articles.
  await expect(editor.item('Heading')).toBeVisible();
  await expect(editor.item('Custom field')).toHaveCount(0);

  const visitor = await (await browser.newContext()).newPage();
  await visitor.goto('/');
  await expect(visitor.getByText(title)).toHaveCount(0);

  await editor.item('Heading').click();
  await editor.text.fill('Made in a module');
  await editor.item('Accordion').click();
  await editor.save();
  await visitor.reload();
  await expect(visitor.getByRole('heading', { name: title })).toBeVisible();
  await expect(visitor.locator(MODULE).getByRole('heading', { name: 'Made in a module' })).toBeVisible();
  expect(await mistakes(visitor, MODULE)).toEqual([]);

  const question = visitor.locator(`${MODULE} .accordion-button`).first();
  const before = await question.getAttribute('aria-expanded');
  await question.click();
  await expect(question).not.toHaveAttribute('aria-expanded', before as string);

  await page.getByRole('button', { name: 'Module settings' }).click();
  await expect(page.locator('#jform_title')).toHaveValue(title);
  const button = page.getByRole('button', { name: 'Edit with Bootcraft' });
  await expect(button).toBeVisible();
  expect(await mistakes(page, '#module-form [data-bootcraft-open]')).toEqual([]);

  // Without a title, the form is not sent.
  await page.locator('#jform_title').fill('');
  await button.click();
  await expect(page.locator('#jform_title')).toHaveClass(/invalid/);
  await page.locator('#jform_title').fill(title);
  await page.locator('select[name="jform[published]"]').selectOption('0');
  await button.click();
  await editor.isReady();
  await expect(editor.canvas.getByRole('heading', { name: 'Made in a module' })).toBeVisible();
  await page.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(page.getByRole('heading', { name: /^Modules/ }).first()).toBeVisible();
  await visitor.reload();
  await expect(visitor.locator(MODULE)).toHaveCount(0);
  await visitor.close();
});

test('fits into every position of Cassiopeia', async ({ administration, browser, page }) => {
  test.setTimeout(400_000);
  void administration;
  const title = `Everywhere ${run}`;
  const editor = await createModule(page, title, 'topbar');
  await editor.load(LAYOUT);
  const id = new URL(page.url()).searchParams.get('id') as string;
  await page.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(page.getByRole('heading', { name: /^Modules/ }).first()).toBeVisible();

  /** Saves Joomla's form for the module, as its button does. */
  const put = async (position: string, published = '1') => {
    const edit = await page.request.get(`${ADMIN}?option=com_modules&client_id=0&task=module.edit&id=${id}`);
    const token = /name="([0-9a-f]{32})" value="1"/.exec(await edit.text())?.[1] ?? '';
    const fields = {
      id, title, position, published, module: 'mod_bootcraft', client_id: '0', access: '1', language: '*',
      showtitle: '1', assignment: '0',
    }; // prettier-ignore
    const form = Object.fromEntries(Object.entries(fields).map(([name, value]) => [`jform[${name}]`, value]));
    const answer = await page.request.post(`${ADMIN}?option=com_modules&layout=edit&client_id=0&id=${id}`, {
      form: { ...form, 'jform[params][layout]': '_:default', task: 'module.save', [token]: '1' },
    });
    expect(await answer.text(), `saving the position ${position}`).toContain('Module saved');
  };

  const visitor = await (await browser.newContext()).newPage();

  // Other tests expect only their own layout on a page, also if this one fails.
  try {
    for (const [position, place] of Object.entries(POSITIONS)) {
      await put(position);
      await visitor.goto('/');
      await expect(visitor.locator(MODULE), position).toHaveCount(1);
      await expect(visitor.locator(place + MODULE), position).toHaveCount(1);

      for (const width of [375, 800, 1280]) {
        await visitor.setViewportSize({ width, height: 800 });
        const found = await measure(visitor);
        const where = `${position} at ${width} px`;

        expect(found, where).toMatchObject({ tooWide: 0, outside: 0, hidden: 0, overlaps: [] });
        // The content of the page keeps the space that it has beside sidebars.
        expect(found.main[1], where).toBeGreaterThan(width === 1280 ? 600 : width * 0.9);
      }
    }
  } finally {
    await put('', '0');
  }

  await visitor.close();
});
