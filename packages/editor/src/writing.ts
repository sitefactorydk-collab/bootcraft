/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Spot } from './template';

/** Marks the place in the preview where somebody writes. */
export const WRITING = 'data-bootcraft-writing';

/**
 * Makes the text of a setting in the preview editable. The caller draws the element again afterwards, which also
 * removes everything that is added here.
 *
 * @returns The element to write in, or null if the text stands next to other things that must not be changed.
 */
export function openSpot({ kind, parent, nodes }: Spot): HTMLElement | null {
  const isAlone = [...parent.childNodes].every((node) => nodes.includes(node));
  let area = parent as HTMLElement;

  if (!isAlone) {
    if (kind === 'richText') {
      return null;
    }

    area = parent.ownerDocument.createElement('span');
    parent.insertBefore(area, nodes[0] ?? null);
    area.append(...nodes);
  }

  area.setAttribute(WRITING, kind);
  area.setAttribute('contenteditable', kind === 'text' ? 'plaintext-only' : 'true');

  // Firefox knows the first value only since version 136.
  if (!area.isContentEditable) {
    area.setAttribute('contenteditable', 'true');
  }

  // GrapesJS lets every element be dragged, so the mouse could not select text.
  for (let element: HTMLElement | null = area; element !== null; element = element.parentElement) {
    if (element.draggable) {
      element.draggable = false;
      undraggable.add(element);
    }
  }

  return area;
}

const undraggable = new Set<HTMLElement>();

export function closeSpot(): void {
  undraggable.forEach((element) => (element.draggable = true));
  undraggable.clear();
}

/** Writing a text without formatting, such as a heading. */
export function writePlainText(
  area: HTMLElement,
  maxLength: number,
  onChange: (text: string) => void,
  onDone: () => void,
): void {
  let last = area.textContent ?? '';

  area.addEventListener('input', () => {
    const text = plain(area.textContent ?? '');

    if (text.length > maxLength) {
      area.textContent = last;
      setCursorAtEnd(area);

      return;
    }

    last = text;
    onChange(text);
  });
  area.addEventListener('keydown', (event) => {
    // The text has only one line.
    if (event.key === 'Enter' && !event.isComposing) {
      event.preventDefault();
      onDone();
    }
  });
  area.addEventListener('paste', (event) => {
    event.preventDefault();
    const text = plain(event.clipboardData?.getData('text/plain') ?? '');
    area.ownerDocument.execCommand('insertText', false, text);
  });
  area.addEventListener('drop', (event) => event.preventDefault());
}

/** Browsers write some spaces as spaces that do not break the line. */
function plain(text: string): string {
  return text.replace(/[\n\r\t\u00a0]+/g, ' ');
}

export function setCursorAtEnd(area: HTMLElement): void {
  const selection = area.ownerDocument.getSelection();
  selection?.selectAllChildren(area);
  selection?.collapseToEnd();
}
