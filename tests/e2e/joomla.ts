/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import type { FrameLocator, Locator, Page } from '@playwright/test';
import { expect, test as base } from '@playwright/test';
import type axe from 'axe-core';

const ADMIN = '/administrator/index.php';
const AXE = readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8');
const RULES = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/** The administration, used as a person uses it. */
export class Administration {
  constructor(readonly page: Page) {}

  async logIn(page: Page = this.page, language?: string): Promise<void> {
    await page.goto(ADMIN);

    if (language !== undefined) {
      await page.locator('select[name="lang"]').selectOption(language);
    }

    await page.locator('input[name="username"]').fill('admin');
    await page.locator('input[name="passwd"]').fill(process.env.BOOTCRAFT_PASSWORD ?? 'Local-test-12345');
    await page.locator('#btn-login-submit').click();
    await expect(page.getByRole('heading', { name: 'Home Dashboard' })).toBeVisible();
  }

  /** Makes a published page and opens it in the editor. */
  async createPage(title: string): Promise<Editor> {
    await this.page.goto(`${ADMIN}?option=com_bootcraft`);
    await this.press(this.page.locator('.button-new, a[href*="page.add"]'));
    await this.page.getByLabel('Title', { exact: false }).first().fill(title);
    await this.page.locator('select[name="jform[published]"]').selectOption('1');
    await this.press(this.page.getByRole('button', { name: 'Edit page content' }));

    return this.editor();
  }

  async openPage(title: string): Promise<Editor> {
    // The list shows only the first 20 pages.
    const search = new URLSearchParams({ option: 'com_bootcraft', 'filter[search]': title });
    await this.page.goto(`${ADMIN}?${search.toString()}`);
    await this.page.getByRole('link', { name: title, exact: true }).click();
    await this.press(this.page.getByRole('button', { name: 'Edit page content' }));

    return this.editor();
  }

  async createMenuItem(title: string, pageTitle: string): Promise<void> {
    const { page } = this;

    await page.goto(`${ADMIN}?option=com_menus&view=item&client_id=0&menutype=mainmenu&layout=edit`);
    await page.locator('#jform_title').fill(title);
    await page.getByRole('button', { name: 'Select', exact: true }).first().click();

    const types = page.frameLocator('iframe[src*="menutypes"]');
    const type = types.getByRole('link', { name: /^Page/ });

    // Joomla shows the list before it reacts to clicks.
    await expect(async () => {
      await types.getByRole('button', { name: 'Bootcraft' }).click();
      await expect(type).toBeVisible({ timeout: 1_000 });
    }).toPass({ timeout: 15_000 });
    await expect(async () => {
      if (await type.isVisible()) {
        await type.click();
      }

      await expect(page.locator('#jform_request_id')).toBeAttached({ timeout: 5_000 });
    }).toPass({ timeout: 20_000 });

    const choice = page.locator('joomla-field-fancy-select').filter({ has: page.locator('#jform_request_id') });

    // Joomla's list never starts if its library loads too late. A person would load the page again, too.
    await expect(async () => {
      if (!(await choice.locator('.choices').isVisible())) {
        await page.waitForLoadState('load');
        await page.waitForTimeout(1_000);
      }

      if (!(await choice.locator('.choices').isVisible())) {
        await page.reload();
      }

      await expect(choice.locator('.choices')).toBeVisible({ timeout: 3_000 });
    }).toPass({ timeout: 30_000 });
    await choice.locator('.choices').click();
    await choice.getByRole('option', { name: pageTitle, exact: true }).click();
    await this.press(page.getByRole('button', { name: 'Save & Close' }));
    await expect(page.getByText('Menu item saved.')).toBeVisible();
  }

  /** Joomla ignores its toolbar buttons until their script is loaded. */
  async press(button: Locator): Promise<void> {
    await expect(button.first()).toBeVisible();
    await this.page.waitForFunction(
      () =>
        document.querySelector('joomla-toolbar-button') === null ||
        customElements.get('joomla-toolbar-button') !== undefined,
    );
    await button.first().click();
  }

  private async editor(): Promise<Editor> {
    const editor = new Editor(this.page);
    await expect(this.page.getByRole('heading', { name: 'Page editor' })).toBeVisible();
    await editor.isReady();

    return editor;
  }
}

/** The page editor. */
export class Editor {
  readonly canvas: FrameLocator;
  readonly wrapper: Locator;
  readonly panel: Locator;
  /** Whether the page is saved. */
  readonly status: Locator;
  /** What has just happened. */
  readonly message: Locator;
  readonly tree: Locator;
  readonly text: Locator;

  constructor(readonly page: Page) {
    this.canvas = page.frameLocator('iframe[title="Page preview"]');
    this.wrapper = this.canvas.locator('[data-gjs-type="wrapper"]');
    this.panel = page.getByRole('region', { name: 'Settings' });
    this.status = page.locator('.bootcraft-status');
    this.message = page.locator('.bootcraft-message');
    this.tree = page.getByRole('tree', { name: 'Layers' });
    this.text = this.panel.getByRole('textbox', { name: 'Text' });
  }

  async isReady(): Promise<void> {
    // Before the editor starts, it is not inert either.
    await expect(this.page.locator('#bootcraft-editor.bootcraft')).toBeAttached();
    await expect(this.page.locator('#bootcraft-editor')).not.toHaveAttribute('inert');
    await expect(this.wrapper).toBeVisible();
  }

  /** Shows the preview in the size of a device, such as "tablet". */
  async preview(device: string): Promise<void> {
    await this.page.getByLabel('Preview size').selectOption(device);
  }

  item(name: string): Locator {
    return this.page.getByRole('button', { name: `Add ${name}`, exact: true });
  }

  /** Drags with the mouse, in small steps as a hand does, and lets go over a point of the target. */
  async drag(source: Locator, target: Locator, at: { x: number; y: number } = { x: 0.5, y: 0.5 }): Promise<void> {
    const { mouse } = this.page;
    const from = await box(source);

    await mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await mouse.down();
    await mouse.move(from.x + from.width / 2 + 8, from.y + from.height / 2 + 8, { steps: 4 });

    const to = await box(target);
    const x = to.x + to.width * at.x;
    const y = to.y + to.height * at.y;

    await mouse.move(x - 30, y - 10, { steps: 12 });

    // Browsers report a drag only every 50 ms or so. Without a pause, it would be over before the editor sees it.
    for (const offset of [0, 1, 2]) {
      await mouse.move(x + offset, y + offset, { steps: 4 });
      await this.page.waitForTimeout(100);
    }

    await mouse.up();
  }

  /** An element on the page, by its type. */
  element(type: string, index = 0): Locator {
    const name = { section: '.container, .container-fluid', row: '.row', column: '.row > *' }[type] ?? type;

    return this.canvas.locator(name).nth(index);
  }

  /** Copies HTML as another program would, and pastes it into the text editor with the keyboard. */
  async paste(html: string): Promise<void> {
    await this.page.evaluate((data) => {
      const copy = (event: ClipboardEvent) => {
        event.clipboardData?.setData('text/html', data);
        event.preventDefault();
      };
      document.addEventListener('copy', copy, { once: true });
    }, html);
    await this.page.keyboard.press('ControlOrMeta+c');
    await this.page.keyboard.press('ControlOrMeta+v');
  }

  /** Replaces the whole page, as another program would, and opens it. */
  async load(content: string): Promise<void> {
    const status = await this.page.evaluate(async (json) => {
      const { Joomla } = window as unknown as { Joomla: { getOptions(name: string): Record<string, string> } };
      const options = Joomla.getOptions('com_bootcraft.editor');
      const body = new FormData();
      const fields = {
        task: `${options.kind}.saveContent`,
        id: String(options.id),
        content: json,
        revision: String(options.revision),
        [String(options.token)]: '1',
      };
      Object.entries(fields).forEach(([name, value]) => body.set(name, value));

      return (await fetch(`${options.formUrl}&format=json`, { method: 'POST', body })).status;
    }, content);
    expect(status).toBe(200);
    await this.page.reload();
    await this.isReady();
  }

  async save(): Promise<StoredPage> {
    const answer = this.page.waitForResponse(
      (response) => response.ok() && response.request().postData()?.includes('.saveContent') === true,
    );
    await this.page.getByRole('button', { name: 'Save', exact: true }).click();
    const { data } = (await (await answer).json()) as { data: { page: StoredPage } };
    await expect(this.status).toHaveText('Saved');

    return data.page;
  }

  async close(): Promise<void> {
    await this.page.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(this.page.getByRole('heading', { name: 'Bootcraft: Pages' })).toBeVisible();
  }
}

export interface StoredNode {
  id: string;
  type: string;
  props: Record<string, unknown>;
  styles?: Record<string, Record<string, string | number>>;
  children: StoredNode[];
}

export interface StoredPage {
  schemaVersion: number;
  root: StoredNode[];
}

/** "heading", or { row: [...] } for an element with others inside. */
export type Outline = string | Record<string, Outline[]>;

export function outlineOf({ type, children }: StoredNode): Outline {
  return children.length === 0 ? type : { [type]: children.map(outlineOf) };
}

interface Box {
  x: number;
  y: number;
  width: number;
  height: number;
}

async function box(locator: Locator): Promise<Box> {
  let found: Awaited<ReturnType<Locator['boundingBox']>> = null;

  // The editor draws the buttons on an element again when its place changes.
  await expect(async () => {
    await locator.scrollIntoViewIfNeeded({ timeout: 2_000 });
    found = await locator.boundingBox();
    expect(found).not.toBeNull();
  }).toPass({ timeout: 15_000 });

  return found as unknown as Box;
}

/**
 * Firefox reports the first if the page transitions of Joomla 6's administration start while no window is visible.
 * It also reports fonts of the administration that were still on their way when the page was left (NS_BINDING_ABORTED).
 * Chromium reports the last one when Playwright looks into the preview of a draft, which does not run scripts.
 */
const HARMLESS =
  /Skipped ViewTransition due to document being hidden|downloadable font: download failed .*status=2152398850|Blocked script execution in 'about:srcdoc' because the document's frame is sandboxed/;

/**
 * Every test starts logged in, and fails if the browser reports an error or loads something from another server.
 */
export const test = base.extend<{ administration: Administration; trouble: string[] }>({
  trouble: [
    async ({ context, baseURL }, use) => {
      const trouble: string[] = [];

      context.on('console', (message) => {
        if (message.type() === 'error' && !HARMLESS.test(message.text())) {
          trouble.push(`console: ${message.text()} (${message.location().url})`);
        }
      });
      context.on('weberror', (error) => trouble.push(`error: ${error.error().stack ?? error.error().message}`));
      context.on('request', (request) => {
        const url = request.url();

        if (/^(https?|wss?):/.test(url) && !url.startsWith(`${baseURL}/`)) {
          trouble.push(`request to another server: ${url}`);
        }
      });

      await use(trouble);
      expect(trouble).toEqual([]);
    },
    { auto: true },
  ],
  administration: async ({ page }, use) => {
    const administration = new Administration(page);
    await administration.logIn();
    await use(administration);
  },
});

/**
 * What a program can find about WCAG 2.2 AA on a page.
 *
 * @param root Only what is inside is checked, because the rest belongs to Joomla.
 */
export async function mistakes(page: Page, root: string): Promise<string[]> {
  await page.evaluate(AXE);

  return page.evaluate(
    async ({ root, rules }) => {
      const { axe: tool } = window as unknown as { axe: typeof axe };
      const { violations } = await tool.run(
        { include: [[root]], exclude: [['iframe']] },
        { runOnly: { type: 'tag', values: rules } },
      );

      // The name of a layer is its own, and not that of the layers inside. The name of an element in the list is its
      // title, and its description belongs to it as a description.
      const isRight = (id: string, target: unknown) =>
        id === 'label-content-name-mismatch' &&
        document.querySelector(String(target))?.matches('[role="treeitem"], .bootcraft-elements [role="button"]');

      return violations.flatMap(({ id, nodes }) =>
        nodes
          .filter(({ target }) => !isRight(id, target))
          .map(
            ({ target, failureSummary, html }) => `${id}: ${String(target)} ${html.slice(0, 160)} ${failureSummary}`,
          ),
      );
    },
    { root, rules: RULES },
  );
}

/** Position, size and look of everything inside an element. */
export async function looks(container: Locator): Promise<{ look: object; box: number[] }[]> {
  return container.evaluate(async (root) => {
    await root.ownerDocument.fonts.ready;
    const start = root.getBoundingClientRect();
    const view = root.ownerDocument.defaultView as Window;
    const styles = [
      'display', 'color', 'background-color', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height',
      'text-align', 'text-decoration-line', 'margin', 'padding', 'border', 'border-radius', 'box-shadow',
      'letter-spacing', 'text-transform',
    ]; // prettier-ignore

    return [...root.querySelectorAll('*:not(script, track)')].map((item) => {
      const { x, y, width, height } = item.getBoundingClientRect();
      const style = view.getComputedStyle(item);

      return {
        look: {
          tag: item.localName,
          text: item.children.length === 0 ? item.textContent : '',
          style: Object.fromEntries(styles.map((name) => [name, style.getPropertyValue(name)])),
        },
        box: [x - start.x, y - start.y, width, height],
      };
    });
  });
}

export { expect };
