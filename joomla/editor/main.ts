/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type {
  Conflict,
  Design,
  DesignResult,
  FieldValue,
  Host,
  Library,
  Navigation,
  Page,
  Problem,
  SaveResult,
  Schema,
  StoredPage,
  TextKey,
  Versions,
  VisitorTools,
} from '../../packages/editor/src/index';
import { createEditor, TEXTS } from '../../packages/editor/src/index';
import type { MediaOptions } from './media';
import { mediaLibrary } from './media';
import { readStyles } from './styles';

/** What EditorScreen.php sends. */
interface Options {
  kind: 'page' | 'article' | 'module' | 'part';
  id: number;
  token: string;
  /** Belongs to the page that this window has got. */
  revision: string;
  schema: Schema;
  /** The global colours and fonts. The revision belongs to what this window has seen last. */
  design: { design: Design; css: string; revision: string; mayChange: boolean };
  /** Whether this window shows something that is not stored yet, such as the text of an article. */
  isUnsaved: boolean;
  /** The ids of elements that cannot be used as they were saved. */
  unavailable: string[];
  mayUseHtml: boolean;
  mayUseLibrary: boolean;
  /** Whether the user may put sections into the library. */
  mayStore: boolean;
  /** Opens this page in the editor again. */
  editUrl: string;
  settingsUrl: string;
  formUrl: string;
  /** A page without content, in the template of the website. */
  canvasUrl: string;
  bootstrapUrl: string;
  /** A page with an empty place for the header or footer. Null if there is none, and left out for everything else. */
  aroundUrl?: string | null;
  viewUrl: string | null;
  /** Left out if there cannot be any. */
  fields?: FieldValue[];
  navigation: Navigation;
  tools: VisitorTools;
  media: MediaOptions;
}

interface Answer<T> {
  success: boolean;
  message: string | null;
  data: (Partial<T> & { problems?: Problem[] }) | null;
}

declare const Joomla: {
  getOptions(name: string): Options;
  Text: { _(key: string, fallback: string): string };
};

const OPTIONS = 'com_bootcraft.editor';

/** What is called differently if the editor does not show a page. */
const OTHER_TEXTS: Record<Options['kind'], Partial<Record<TextKey, string>>> = {
  page: {},
  article: { editor: 'ARTICLE_EDITOR', pageSettings: 'ARTICLE_SETTINGS', viewPage: 'VIEW_ARTICLE' },
  module: { editor: 'MODULE_EDITOR', pageSettings: 'MODULE_SETTINGS' },
  part: { editor: 'PART_EDITOR', pageSettings: 'PART_SETTINGS' },
};

function translate(key: TextKey, ...values: string[]): string {
  // addElement -> COM_BOOTCRAFT_EDITOR_ADD_ELEMENT
  const own = key.replace(/[A-Z]/g, (letter) => `_${letter}`).toUpperCase();
  const name = OTHER_TEXTS[Joomla.getOptions(OPTIONS).kind][key] ?? own;
  let i = 0;

  return Joomla.Text._(`COM_BOOTCRAFT_EDITOR_${name}`, TEXTS[key]).replace(/%s/g, () => values[i++] ?? '');
}

function post(options: Options, task: string, fields: Record<string, string>): FormData {
  const data = new FormData();
  const all = { option: 'com_bootcraft', task, id: String(options.id), [options.token]: '1', ...fields };
  Object.entries(all).forEach(([name, value]) => data.set(name, value));

  return data;
}

/**
 * The answer of a task. It is null if the task was not reached or needs a new form token, for example because
 * the user has been logged out.
 */
async function sendOnce<T>(options: Options, task: string, fields: Record<string, string>): Promise<Answer<T> | null> {
  const body = post(options, task, fields);

  try {
    const response = await fetch(`${options.formUrl}&format=json`, { method: 'POST', body });
    const answer: Answer<T> | null = await response.json();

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

async function send<T>(options: Options, task: string, fields: Record<string, string>): Promise<Answer<T>> {
  let answer = await sendOnce<T>(options, task, fields);

  if (answer === null && (await reconnect(options))) {
    answer = await sendOnce<T>(options, task, fields);
  }

  const text = 'Check your connection. If you were logged out, log in again in another tab, then save here.';

  return answer ?? { success: false, message: Joomla.Text._('COM_BOOTCRAFT_EDITOR_NO_ANSWER', text), data: null };
}

async function save(options: Options, page: Page, revision: string): Promise<SaveResult> {
  const { success, message, data } = await send<{ page: Page; revision: string; conflict: Conflict }>(
    options,
    `${options.kind}.saveContent`,
    { content: JSON.stringify(page), revision },
  );

  return success && data?.page !== undefined && data.revision !== undefined
    ? { ok: true, page: data.page, revision: data.revision }
    : {
        ok: false,
        message: message ?? '',
        problems: data?.problems ?? [],
        ...(data?.conflict === undefined ? {} : { conflict: data.conflict }),
      };
}

/** The same as send(), but it throws if the task has failed. */
async function get<T>(options: Options, task: string, fields: Record<string, string> = {}): Promise<T> {
  const { success, message, data } = await send<T>(options, task, fields);

  if (!success || data === null) {
    throw new Error([message ?? '', ...(data?.problems ?? []).map((problem) => problem.message)].join(' '));
  }

  return data as T;
}

function versionsOf(options: Options): Versions {
  return {
    list: () => get(options, `${options.kind}.versions`),
    read: (version) => get<StoredPage>(options, `${options.kind}.version`, { version }),
  };
}

function libraryOf(options: Options): Library {
  return {
    list: () => get(options, 'library.all'),
    readSection: (section) => get<StoredPage>(options, 'library.section', { section }),
    readTemplate: (template) => get<StoredPage>(options, 'library.template', { template }),
    removeSection: (section) => get(options, 'library.remove', { section }),
    ...(options.mayStore
      ? { addSection: (title, page) => get(options, 'library.add', { title, content: JSON.stringify(page) }) }
      : {}),
  };
}

async function saveDesign(options: Options, design: Design): Promise<DesignResult> {
  const { success, message, data } = await send<Options['design']>(options, 'design.save', {
    design: JSON.stringify(design),
    revision: options.design.revision,
  });

  if (!success || data?.design === undefined || data.css === undefined || data.revision === undefined) {
    return { ok: false, message: message ?? '', problems: data?.problems ?? [] };
  }

  options.design.revision = data.revision;

  return { ok: true, design: data.design, css: data.css };
}

function close(options: Options): void {
  const form = document.createElement('form');
  form.method = 'post';
  form.action = options.formUrl;

  post(options, `${options.kind}.cancel`, {}).forEach((value, name) => {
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
    save: (page, revision) => save(options, page, revision),
    versions: versionsOf(options),
    ...(options.mayUseLibrary ? { library: libraryOf(options) } : {}),
    ...(options.design.mayChange ? { saveDesign: (design: Design) => saveDesign(options, design) } : {}),
    canvasStyles: () => readStyles(options.canvasUrl, options.bootstrapUrl, options.aroundUrl),
    close: () => close(options),
    media: mediaLibrary(options.media, translate, () => options.token),
    navigation: options.navigation,
    tools: options.tools,
    openSettings: () => location.assign(options.settingsUrl),
    ...(options.viewUrl === null ? {} : { viewUrl: options.viewUrl }),
    ...(options.fields === undefined ? {} : { fields: options.fields }),
  };

  try {
    const page = JSON.parse(container.dataset.page ?? '') as Page;
    const { schema, unavailable, mayUseHtml, design, revision, isUnsaved } = options;
    await createEditor(container, { page, schema, host, unavailable, mayUseHtml, design, revision, isUnsaved });
  } catch (error) {
    container.textContent = translate('loadFailed');
    throw error;
  }
}

const container = document.getElementById('bootcraft-editor');

if (container !== null) {
  void start(container);
}
