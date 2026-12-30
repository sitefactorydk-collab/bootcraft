/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Elements, Props, Setting, Styles } from './schema';

/** One element as it is stored. */
export interface PageNode {
  id: string;
  type: string;
  version: number;
  props: Props;
  /** Left out if there are none. */
  styles?: Styles;
  children: PageNode[];
}

/** The stored page. This is the only format that leaves the editor. */
export interface Page {
  schemaVersion: number;
  root: PageNode[];
}

const ID_LETTERS = 'abcdefghijklmnopqrstuvwxyz0123456789';

export function newId(): string {
  // Only 32 of them are used, so that every one is equally likely.
  return [...crypto.getRandomValues(new Uint8Array(10))].map((byte) => ID_LETTERS[byte % 32]).join('');
}

/**
 * Whether the element cannot be used here, because its add-on is missing, older, or does not fit what was saved. It
 * must stay exactly as it is.
 */
export function isUnavailable(node: PageNode, elements: Elements): boolean {
  const definition = elements.get(node.type);

  return definition === undefined || node.version > definition.version || elements.unavailable.has(node.id);
}

export function defaults(settings: Setting[]): Props {
  return Object.fromEntries(settings.map((setting) => [setting.name, structuredClone(setting.default)]));
}

export function createNode(type: string, elements: Elements, props: Props = {}, children: PageNode[] = []): PageNode {
  const definition = elements.get(type);

  if (definition === undefined) {
    throw new Error(`There is no element of type ${type}`);
  }

  return {
    id: newId(),
    type,
    version: definition.version,
    props: { ...defaults(definition.settings), ...props },
    children,
  };
}

/**
 * A new element as the user gets it. A row without columns, or tabs without a tab, would be of no use. So an element that
 * can contain only one kind of others comes with two of them.
 */
export function createForUser(type: string, elements: Elements): PageNode {
  const part = elements.partOf(type);

  if (part === undefined) {
    return createNode(type, elements);
  }

  const title = elements.get(part)?.settings.find((setting) => setting.type === 'text' && setting.default !== '');
  const parts = [1, 2].map((number) =>
    createNode(part, elements, {
      ...(part === 'column' ? { span: { base: 12, md: 6 } } : {}),
      // "Tab 1" and "Tab 2", because two with the same name could not be told apart.
      ...(title === undefined ? {} : { [title.name]: `${String(title.default)} ${number}` }),
    }),
  );

  return createNode(type, elements, {}, parts);
}

/**
 * Compares two values as JSON does: the order of keys does not matter.
 */
export function isSame(a: unknown, b: unknown): boolean {
  return JSON.stringify(sorted(a)) === JSON.stringify(sorted(b));
}

/** The same for whole pages, but fast: what did not change is usually the same object. */
export function isSamePage(a: Page, b: Page): boolean {
  return a === b || (a.schemaVersion === b.schemaVersion && isSameList(a.root, b.root));
}

function isSameList(a: PageNode[], b: PageNode[]): boolean {
  return a === b || (a.length === b.length && a.every((node, i) => isSameNode(node, b[i] as PageNode)));
}

function isSameNode(a: PageNode, b: PageNode): boolean {
  return (
    a === b ||
    (a.id === b.id &&
      a.type === b.type &&
      a.version === b.version &&
      (a.props === b.props || isSame(a.props, b.props)) &&
      (a.styles === b.styles || isSame(a.styles, b.styles)) &&
      isSameList(a.children, b.children))
  );
}

function sorted(value: unknown): unknown {
  if (Array.isArray(value)) {
    return value.map(sorted);
  }

  if (value !== null && typeof value === 'object') {
    const entries = Object.entries(value).map(([key, item]) => [key, sorted(item)] as const);

    return Object.fromEntries(entries.sort(([a], [b]) => (a < b ? -1 : 1)));
  }

  return value;
}
