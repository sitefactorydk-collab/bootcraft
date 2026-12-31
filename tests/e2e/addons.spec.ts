/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Locator } from '@playwright/test';
import { expect, looks, test } from './joomla';

/** The FAQ example, as somebody edits it and as visitors use it. tests/joomla/install-cycle.sh has installed it. */
const TYPE = 'Example FAQ';

const question = (question: string, answer: string, anchor = '') => ({ question, answer: `<p>${answer}</p>`, anchor });

const FAQ = {
  heading: 'Questions',
  description: '<p>Press a question.</p>',
  noResults: 'Nothing found',
  deepLinks: true,
  columns: { base: 1, lg: 2 },
  categories: [
    {
      title: 'Before',
      questions: [question('Booking', 'Pay by card or <b>MobilePay</b>.'), question('Dogs', 'On a lead.', 'dog')],
    },
    { title: 'Arrival', questions: [question('Check-in', 'From 2 pm. Bring your card.')] },
    { title: 'After', questions: [question('Check-out', 'Before 10 am.'), question('Lost and found', 'Call us.')] },
  ],
};

const content = (props: object): string =>
  JSON.stringify({
    schemaVersion: 2,
    root: [
      {
        id: 's1',
        type: 'section',
        version: 1,
        props: {},
        children: [{ id: 'f1', type: 'example/faq', version: 1, props, children: [] }],
      },
    ],
  });

let title = '';

test.beforeEach(({ browserName }, { title: name }) => {
  title = `${name} (${browserName}, ${Date.now()})`;
});

test('fill in the FAQ with the keyboard', async ({ administration, page: tab }) => {
  const editor = await administration.createPage(title);
  const { keyboard } = tab;
  const { panel, canvas } = editor;
  const button = (name: string, within: Locator = panel): Locator => within.getByRole('button', { name, exact: true });

  await editor.item(TYPE).focus();
  await keyboard.press('Enter');
  await expect(canvas.getByRole('heading', { name: 'Frequently asked questions' })).toBeVisible();

  const category = panel.locator('.bootcraft-item').first();
  await expect(category).toHaveCSS('border-top-width', '1px');
  await expect(panel.locator('.bootcraft-group').last()).toHaveCSS('border-top-width', '1px');
  await category.locator('summary').first().press('Enter');
  await expect(category.locator('summary').first()).toHaveCSS('margin-bottom', '0px');
  await category.getByLabel('Title').first().fill('Camping');
  await expect(canvas.getByRole('heading', { name: 'Camping' })).toBeVisible();

  await button('Add Question', category).focus();
  await keyboard.press('Enter');
  await keyboard.type('Can I bring a tent?');
  const added = category.locator('.bootcraft-item').last();
  await added.getByRole('textbox', { name: 'Answer' }).focus();
  await keyboard.type('Yes, of course.');
  await expect(canvas.locator('.examplefaq-text')).toHaveText(['How do I book?', 'Can I bring a tent?']);
  await expect(canvas.locator('.examplefaq-content').last()).toHaveText('Yes, of course.');
  await button('Move up', added).press('Enter');
  await expect(canvas.locator('.examplefaq-text')).toHaveText(['Can I bring a tent?', 'How do I book?']);

  // The colour, and settings that depend on others.
  await panel.locator('summary', { hasText: 'Layout and design' }).press('Enter');
  await panel.getByRole('textbox', { name: /^Accent colour(: Own colour)?$/ }).fill('#a00');
  await panel.locator('summary', { hasText: 'Heading and search' }).press('Enter');
  await expect(panel.getByLabel('Text in the search field')).toBeVisible();
  await panel.getByLabel('Show search').press('Space');
  await expect(panel.getByLabel('Text in the search field')).toBeHidden();
  await expect(canvas.locator('.examplefaq-search')).toHaveCount(0);

  await panel.locator('summary', { hasText: 'Features' }).press('Enter');
  await panel.getByRole('slider', { name: 'Distance from the top' }).press('ArrowRight');
  await expect(panel.locator('.bootcraft-slider output')).toHaveText('51');

  const saved = await editor.save();
  expect(saved.root[0]?.children[0]).toMatchObject({
    type: 'example/faq',
    props: {
      accent: '#aa0000',
      showSearch: false,
      scrollOffset: 51,
      categories: [
        {
          title: 'Camping',
          questions: [{ question: 'Can I bring a tent?', answer: '<p>Yes, of course.</p>' }, { visible: true }],
        },
      ],
    },
  });
  await editor.close();
});

test('a click on a button inside an element selects the element', async ({ administration }) => {
  const editor = await administration.createPage(title);
  await editor.load(content(FAQ));
  await editor.canvas.getByRole('heading', { name: 'Questions' }).click();
  await editor.panel.getByRole('button', { name: 'Page', exact: true }).click();
  // By its place, as with a mouse. The button itself does not react here.
  await editor.canvas.getByText('Dogs').click({ force: true });
  await expect(editor.panel.getByRole('heading', { name: TYPE })).toBeVisible();
  await expect(editor.canvas.locator('.examplefaq-item').first()).not.toHaveClass(/is-open/);
});

test('the preview of the FAQ looks like the public page', async ({ administration, page: tab, browser, baseURL }) => {
  const editor = await administration.createPage(title);
  await editor.load(content(FAQ));
  const id = new URL(tab.url()).searchParams.get('id');
  // Without the script of the add-on, because the preview does not run it either.
  const visitor = await browser.newContext({ locale: 'en-GB' });
  await visitor.route('**/media/plg_bootcraft_examplefaq/js/**', (route) =>
    route.fulfill({ contentType: 'text/javascript', body: '' }),
  );
  const site = await visitor.newPage();

  for (const [device, width] of [
    ['desktop', 1280],
    ['phone', 375],
  ] as const) {
    await editor.preview(device);
    await site.setViewportSize({ width, height: 900 });
    await site.goto(`${baseURL}/index.php?option=com_bootcraft&view=page&tmpl=component&id=${id}`);
    const visible = await looks(site.locator('.com-bootcraft-page'));
    expect(visible.length).toBeGreaterThan(40);
    await expect(async () => {
      expect((await looks(editor.wrapper)).map(({ look }) => look)).toEqual(visible.map(({ look }) => look));
    }).toPass({ timeout: 15_000 });
  }

  await visitor.close();
});

test('visitors open, search and link to questions', async ({ administration, page: tab, browser, baseURL }) => {
  const editor = await administration.createPage(title);
  await editor.load(content(FAQ));
  const id = new URL(tab.url()).searchParams.get('id');
  await editor.close();

  const visitor = await browser.newContext({ viewport: { width: 1280, height: 600 }, locale: 'en-GB' });
  const site = await visitor.newPage();
  const errors: Error[] = [];
  // WebKit reports it as an error if a size changes again while sizes are measured. It then measures once more.
  const isHarmless = ({ message }: Error) => message.startsWith('ResizeObserver loop completed');
  site.on('pageerror', (error) => isHarmless(error) || errors.push(error));
  const address = `${baseURL}/index.php?option=com_bootcraft&view=page&id=${id}`;
  await site.goto(address);

  const toggle = (name: string): Locator => site.getByRole('button', { name, exact: true });
  const answer = (text: string): Locator => site.locator('.examplefaq-content', { hasText: text });
  const cards = site.locator('.examplefaq-card:visible .examplefaq-category');
  const search = site.getByRole('searchbox', { name: 'Search the questions' });

  await test.step('cards stand in columns, in reading order', async () => {
    const columns = site.locator('.examplefaq-column');
    await expect(columns).toHaveCount(2);
    await expect(columns.first().locator('.examplefaq-category')).toHaveText(['Before', 'After']);
    await site.setViewportSize({ width: 600, height: 600 });
    await expect(columns).toHaveCount(1);
    await expect(cards).toHaveText(['Before', 'Arrival', 'After']);
    await site.setViewportSize({ width: 1280, height: 600 });
    await expect(columns).toHaveCount(2);
  });

  await test.step('one answer is open at a time, also with the keyboard', async () => {
    await expect(answer('MobilePay')).toBeHidden();
    await toggle('Booking').focus();
    await site.keyboard.press('Enter');
    await expect(answer('MobilePay')).toBeVisible();
    await expect(toggle('Booking')).toHaveAttribute('aria-expanded', 'true');
    await expect(toggle('Booking')).toBeFocused();
    expect(new URL(site.url()).hash).toBe('#booking');
    await toggle('Dogs').click();
    await expect(answer('On a lead')).toBeVisible();
    await expect(answer('MobilePay')).toBeHidden();
    expect(new URL(site.url()).hash).toBe('#dog');
  });

  await test.step('the search filters, marks and opens', async () => {
    await search.fill('card CHECK');
    await expect(cards).toHaveText(['Arrival']);
    await expect(answer('From 2 pm')).toBeVisible();
    await expect(site.locator('.examplefaq-mark')).toHaveText(['Check', 'card']);
    await search.fill('card');
    await expect(cards).toHaveText(['Before', 'Arrival']);
    await toggle('Booking').click();
    await expect(answer('From 2 pm')).toBeVisible();
    await search.fill('(xyz');
    await expect(cards).toHaveCount(0);
    await expect(site.getByRole('status').filter({ hasText: 'Nothing found' })).toBeVisible();
    await search.press('Escape');
    await expect(search).toHaveValue('');
    await expect(cards).toHaveCount(3);
    await expect(site.locator('.examplefaq-mark')).toHaveCount(0);
    await expect(answer('On a lead')).toBeVisible();
    await expect(answer('From 2 pm')).toBeHidden();
    await search.fill('dog');
    await toggle('Clear search').click();
    await expect(search).toBeFocused();
    await expect(cards).toHaveCount(3);
  });

  await test.step('a deep link opens its answer', async () => {
    await site.goto('about:blank');
    await site.goto(`${address}#check-out`);
    await expect(answer('Before 10 am')).toBeVisible();
    await expect(toggle('Check-out')).toBeFocused();
    await expect(toggle('Check-out')).toBeInViewport();
    await site.evaluate(() => (location.hash = '#dog'));
    await expect(answer('On a lead')).toBeVisible();
    await expect(answer('Before 10 am')).toBeHidden();
  });

  expect(errors).toEqual([]);
  await visitor.close();
});
