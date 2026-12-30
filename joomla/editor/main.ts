/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Host, Page, Problem, SaveResult, Schema, TextKey } from '../../packages/editor/src/index';
import { createEditor, TEXTS } from '../../packages/editor/src/index';
import { readStyles } from './styles';

/** What the builder layout of the page view sends. */
interface Options {
  id: number;
  token: string;
  schema: Schema;
  /** The ids of elements that cannot be used as they were saved. */
  unavailable: string[];
  /** Opens this page in the editor again. */
  editUrl: string;
  settingsUrl: string;
  formUrl: string;
  /** A page without content, in the template of the website. */
  canvasUrl: string;
  bootstrapUrl: string;
  viewUrl: string | null;
}

interface Answer {
  success: boolean;
  message: string | null;
  data: { page?: Page; problems?: Problem[] } | null;
}

declare const Joomla: {
  getOptions(name: string): Options;
  Text: { _(key: string, fallback: string): string };
};

const OPTIONS = 'com_sfpagebuilder.editor';

function translate(key: TextKey, ...values: string[]): string {
  // addElement -> COM_SFPAGEBUILDER_EDITOR_ADD_ELEMENT
  const name = key.replace(/[A-Z]/g, (letter) => `_${letter}`).toUpperCase();
  let i = 0;

  return Joomla.Text._(`COM_SFPAGEBUILDER_EDITOR_${name}`, TEXTS[key]).replace(/%s/g, () => values[i++] ?? '');
}

function post(options: Options, task: string, fields: Record<string, string>): FormData {
  const data = new FormData();
  const all = { option: 'com_sfpagebuilder', task, id: String(options.id), [options.token]: '1', ...fields };
  Object.entries(all).forEach(([name, value]) => data.set(name, value));

  return data;
}

/**
 * The answer of the save task. It is null if the task was not reached or needs a new form token, for example because
 * the user has been logged out.
 */
async function send(options: Options, page: Page): Promise<Answer | null> {
  const body = post(options, 'page.saveContent', { content: JSON.stringify(page) });

  try {
    const response = await fetch(`${options.formUrl}&format=json`, { method: 'POST', body });
    const answer: Answer | null = await response.json();

    return typeof answer?.success === 'boolean' && answer.data ? answer : null;
  } catch {
    return null;
  }
}

/**
 * After logging in again, the form token is a new one, and Joomla has forgotten that this page is open.
 */
async function reconnect(options: Options): Promise<boolean> {
  try {
    const html = await (await fetch(options.editUrl)).text();
    const page = new DOMParser().parseFromString(html, 'text/html');

    for (const script of page.querySelectorAll('script.joomla-script-options')) {
      const found = JSON.parse(script.textContent ?? '{}')[OPTIONS] as Options | undefined;

      if (found !== undefined) {
        options.token = found.token;

        return true;
      }
    }
  } catch {
    // No connection. The caller tells the user.
  }

  return false;
}

async function save(options: Options, page: Page): Promise<SaveResult> {
  let answer = await send(options, page);

  if (answer === null && (await reconnect(options))) {
    answer = await send(options, page);
  }

  if (answer === null) {
    const text = 'Check your connection. If you were logged out, log in again in another tab, then save here.';

    return { ok: false, message: Joomla.Text._('COM_SFPAGEBUILDER_EDITOR_NO_ANSWER', text), problems: [] };
  }

  if (!answer.success || answer.data?.page === undefined) {
    return { ok: false, message: answer.message ?? '', problems: answer.data?.problems ?? [] };
  }

  return { ok: true, page: answer.data.page };
}

function close(options: Options): void {
  const form = document.createElement('form');
  form.method = 'post';
  form.action = options.formUrl;

  post(options, 'page.cancel', {}).forEach((value, name) => {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = String(value);
    form.append(input);
  });

  document.body.append(form);
  form.submit();
}

async function start(container: HTMLElement): Promise<void> {
  const options = Joomla.getOptions(OPTIONS);
  const host: Host = {
    translate,
    save: (page) => save(options, page),
    canvasStyles: () => readStyles(options.canvasUrl, options.bootstrapUrl),
    close: () => close(options),
    openSettings: () => location.assign(options.settingsUrl),
    ...(options.viewUrl === null ? {} : { viewUrl: options.viewUrl }),
  };

  try {
    const page = JSON.parse(container.dataset.page ?? '') as Page;
    await createEditor(container, { page, schema: options.schema, host, unavailable: options.unavailable });
  } catch (error) {
    container.textContent = translate('loadFailed');
    throw error;
  }
}

const container = document.getElementById('sfpb-editor');

if (container !== null) {
  void start(container);
}
