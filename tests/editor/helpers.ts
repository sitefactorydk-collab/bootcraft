/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { execFileSync } from 'node:child_process';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import type { Component, Editor } from 'grapesjs';
import { startCanvas } from '../../packages/editor/src/canvas';
import { LABEL, OPEN, PLACEHOLDER, SLOT } from '../../packages/editor/src/canvas-element';
import { PASSWORD } from '../../packages/editor/src/passwords';
import { RAW } from '../../packages/editor/src/raw-html';
import type { FieldValue, MenuEntry, Navigation, Translate, VisitorTools } from '../../packages/editor/src/index';
import { TEXTS } from '../../packages/editor/src/index';
import type { Page } from '../../packages/editor/src/page';
import type { Schema } from '../../packages/editor/src/schema';
import { Elements } from '../../packages/editor/src/schema';

const PAGES = 'tests/fixtures/pages';

export function php<T>(task: string, input: unknown = null): T {
  const output = execFileSync('php', ['tests/editor/php.php', task], {
    input: JSON.stringify(input),
    maxBuffer: 64 * 1024 * 1024,
  });

  return JSON.parse(output.toString()) as T;
}

/** The custom fields of an article. tests/editor/php.php has the same ones. */
const fields: FieldValue[] = [
  {
    name: 'opening-hours',
    title: 'Opening hours',
    html: '<span>9 &amp; <b>10</b></span>',
    labelled: '<i>Opening hours:</i> <span>9 &amp; <b>10</b></span>',
  },
  { name: 'empty', title: 'Empty', html: ' ', labelled: '' },
];

export const navigation: Navigation = {
  home: '/en/',
  menus: [
    { name: 'mainmenu', title: 'Main Menu', entries: php<MenuEntry[]>('menu') },
    { name: 'empty', title: 'Empty', entries: [] },
  ],
};

export const tools = php<VisitorTools>('tools');

export const elements = new Elements(php<Schema>('schema'), undefined, true, fields, navigation, tools);

export const translate: Translate = (key, ...values) => {
  let i = 0;

  return TEXTS[key].replace(/%s/g, () => values[i++] ?? '');
};

/** The sample pages, as the server hands them to the editor: complete with defaults. */
export function samplePages(): { name: string; page: Page; html: string; css: string }[] {
  const names = readdirSync(PAGES).filter((name) => name.endsWith('.json'));
  const files = names.map((name) => readFileSync(`${PAGES}/${name}`, 'utf8'));

  return php<string[]>('save', files).map((json, i) => ({
    name: names[i] as string,
    page: JSON.parse(json) as Page,
    html: readFileSync(`${PAGES}/${names[i]}`.replace(/json$/, 'html'), 'utf8').trimEnd(),
    css: cssOf(`${PAGES}/${names[i]}`.replace(/json$/, 'css')),
  }));
}

const cssOf = (file: string) => (existsSync(file) ? readFileSync(file, 'utf8').trimEnd() : '');

export async function openCanvas(page: Page): Promise<Editor> {
  const container = document.createElement('div');
  document.body.replaceChildren(container);

  return startCanvas(
    container,
    page,
    elements,
    { head: '', htmlAttributes: {}, bodyAttributes: {}, rootClass: '' },
    translate,
  );
}

/**
 * The HTML in the preview, without what GrapesJS and the editor add for themselves.
 */
export function previewHtml(editor: Editor): string {
  const copy = ((editor.getWrapper() as Component).getEl() as HTMLElement).cloneNode(true) as HTMLElement;

  for (const placeholder of copy.querySelectorAll(`[${PLACEHOLDER}]`)) {
    // Together with one of the line breaks around it.
    (placeholder.nextSibling?.nodeType === Node.TEXT_NODE
      ? placeholder.nextSibling
      : placeholder.previousSibling
    )?.remove();
    placeholder.remove();
  }

  for (const element of copy.querySelectorAll('[data-gjs-type]')) {
    ['draggable', 'data-gjs-type', 'data-gjs-highlightable'].forEach((name) => element.removeAttribute(name));

    // Those of templates begin with "bootcraft-". All others are from GrapesJS.
    if (!element.id.startsWith('bootcraft-')) {
      element.removeAttribute('id');
    }

    element.classList.remove('gjs-selected');

    if (element.classList.length === 0) {
      element.removeAttribute('class');
    }
  }

  // Raw HTML and the values of custom fields are in frames, where they cannot do any harm.
  for (const frame of copy.querySelectorAll<HTMLIFrameElement>(`iframe[${RAW}]`)) {
    const inside = document.createElement('template');
    inside.innerHTML = frame.getAttribute(RAW) ?? '';
    frame.replaceWith(inside.content);
  }

  for (const field of copy.querySelectorAll(`[${PASSWORD}]`)) {
    field.setAttribute('type', 'password');
    field.setAttribute('autocomplete', 'current-password');
    field.removeAttribute(PASSWORD);
  }

  for (const name of [SLOT, LABEL, OPEN]) {
    copy.querySelectorAll(`[${name}]`).forEach((element) => element.removeAttribute(name));
  }

  return normalised(copy.innerHTML);
}

/** Writes HTML the way this DOM does, so that only real differences count. */
export function normalised(html: string): string {
  const element = document.createElement('div');
  element.innerHTML = html;

  for (const tag of element.querySelectorAll('*')) {
    // The order of attributes has no meaning.
    const attributes = [...tag.attributes].sort((a, b) => (a.name < b.name ? -1 : 1));
    attributes.forEach(({ name }) => tag.removeAttribute(name));
    attributes.forEach(({ name, value }) => tag.setAttribute(name, value));
  }

  return element.innerHTML.replaceAll('<!---->', '');
}
