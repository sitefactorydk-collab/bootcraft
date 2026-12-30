/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { TextKey, Translate } from './host';

/** Everything that has a shortcut. The buttons for it use the same names. */
export type Action =
  | 'save'
  | 'undo'
  | 'redo'
  | 'copy'
  | 'cut'
  | 'paste'
  | 'duplicate'
  | 'delete'
  | 'moveUp'
  | 'moveDown'
  | 'selectParent'
  | 'write'
  | 'nextArea'
  | 'shortcuts';

interface Shortcut {
  action: Action;
  /** As in KeyboardEvent.key, in lower case. */
  key: string;
  /** Ctrl, or Command on a Mac. */
  mod?: boolean;
  /** undefined: it does not matter, because some keyboards need Shift for the sign. */
  shift?: boolean | undefined;
  alt?: boolean;
  /** Also while typing. All others leave the keys to the text field. */
  always?: boolean;
  /** Works, but is not in the list. */
  silent?: boolean;
}

const SHORTCUTS: Shortcut[] = [
  { action: 'save', key: 's', mod: true, always: true },
  { action: 'undo', key: 'z', mod: true, always: true },
  { action: 'redo', key: 'z', mod: true, shift: true, always: true },
  { action: 'redo', key: 'y', mod: true, always: true, silent: true },
  { action: 'copy', key: 'c', mod: true },
  { action: 'cut', key: 'x', mod: true },
  { action: 'paste', key: 'v', mod: true },
  { action: 'duplicate', key: 'd', mod: true },
  { action: 'delete', key: 'delete' },
  { action: 'delete', key: 'backspace', silent: true },
  { action: 'moveUp', key: 'arrowup', alt: true },
  { action: 'moveDown', key: 'arrowdown', alt: true },
  { action: 'selectParent', key: 'escape' },
  { action: 'write', key: 'f2' },
  { action: 'nextArea', key: 'f6', shift: undefined, always: true },
  { action: 'shortcuts', key: '/', mod: true, shift: undefined, always: true },
];

const isMac = /Mac|iPhone|iPad/.test(navigator.platform);

/** What the user wants, or null if the keys mean nothing here. */
export function actionFor(event: KeyboardEvent): Action | null {
  const key = event.key.toLowerCase();
  const mod = isMac ? event.metaKey : event.ctrlKey;
  const other = isMac ? event.ctrlKey : event.metaKey;
  const typing = isTyping(event.target);

  if (other || event.isComposing) {
    return null;
  }

  const found = SHORTCUTS.find(
    (item) =>
      item.key === key &&
      (item.mod ?? false) === mod &&
      (item.alt ?? false) === event.altKey &&
      (('shift' in item && item.shift === undefined) || (item.shift ?? false) === event.shiftKey) &&
      (item.always === true || !typing),
  );

  // Text that is selected is what the user wants to copy.
  if (found?.action === 'copy' && (event.target as Node | null)?.ownerDocument?.getSelection()?.isCollapsed === false) {
    return null;
  }

  return found?.action ?? null;
}

/** Nodes in the preview belong to another window, where "instanceof" does not work. */
export function isTyping(target: EventTarget | null): boolean {
  return (target as Partial<Element> | null)?.closest?.('input, select, textarea, [contenteditable]') != null;
}

/** For people, for example "Ctrl+Shift+Z". */
export function keysFor(action: Action, translate: Translate): string {
  const shortcut = SHORTCUTS.find((item) => item.action === action && item.silent !== true);

  if (shortcut === undefined) {
    return '';
  }

  const names: Record<string, TextKey> = {
    delete: 'keyDelete',
    escape: 'keyEscape',
    arrowup: 'keyUp',
    arrowdown: 'keyDown',
  };
  const name = names[shortcut.key];

  return [
    shortcut.mod === true ? (isMac ? '⌘' : translate('keyCtrl')) : null,
    shortcut.alt === true ? (isMac ? '⌥' : translate('keyAlt')) : null,
    shortcut.shift === true ? translate('keyShift') : null,
    name === undefined ? shortcut.key.toUpperCase() : translate(name),
  ]
    .filter((part) => part !== null)
    .join('+');
}

/** For screen readers, which read the keys of a button from its attribute "aria-keyshortcuts". */
export function ariaKeys(action: Action): string | undefined {
  const shortcut = SHORTCUTS.find((item) => item.action === action && item.silent !== true);

  if (shortcut === undefined) {
    return undefined;
  }

  const names: Record<string, string> = {
    delete: 'Delete',
    escape: 'Escape',
    arrowup: 'ArrowUp',
    arrowdown: 'ArrowDown',
  };

  return [
    shortcut.mod === true ? (isMac ? 'Meta' : 'Control') : null,
    shortcut.alt === true ? 'Alt' : null,
    shortcut.shift === true ? 'Shift' : null,
    names[shortcut.key] ?? shortcut.key.toUpperCase(),
  ]
    .filter((part) => part !== null)
    .join('+');
}

/** The list for the user, in this order. */
export const LISTED: Action[] = [...new Set(SHORTCUTS.map(({ action }) => action))];
