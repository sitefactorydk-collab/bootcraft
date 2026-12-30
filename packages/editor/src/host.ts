/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Page } from './page';

/** Every text of the editor. A CMS translates them; %s stands for a value. */
export const TEXTS = {
  addedElement: '%s added',
  addElement: 'Add %s',
  allScreens: 'All screens',
  bold: 'Bold',
  bulletList: 'Bulleted list',
  cannotCopy: 'This cannot be copied, because it contains an element that is not available.',
  cannotPaste: 'There is nothing to paste that fits here.',
  canvas: 'Page preview',
  close: 'Close',
  content: 'Inside this element',
  contentElements: 'Content',
  copied: '%s copied',
  copy: 'Copy',
  cut: 'Cut',
  delete: 'Delete',
  deletedElement: '%s deleted',
  desktop: 'Desktop',
  device: 'Preview size',
  discard: 'Discard changes',
  duplicate: 'Duplicate',
  editor: 'Page editor',
  elements: 'Elements',
  elementsFound: '%s found',
  elementsHelp: 'Drag an element onto the page, or press it to add it after the selected one.',
  emptyElement: '%s: no text yet',
  emptyPage: 'This page is empty. Drag an element here, or press one in the list.',
  emptyPlace: '%s: empty',
  heading: 'Heading %s',
  invalidColor: 'Enter a colour with six digits, such as #0b6b61.',
  italic: 'Italic',
  keepEditing: 'Keep editing',
  keyAlt: 'Alt',
  keyCtrl: 'Ctrl',
  keyDelete: 'Delete',
  keyDown: 'Down arrow',
  keyEscape: 'Esc',
  keyShift: 'Shift',
  keyUp: 'Up arrow',
  largerScreens: 'Different on larger screens',
  layers: 'Layers',
  layersHelp: 'Everything on the page. Drag an element to move it.',
  layoutElements: 'Layout',
  link: 'Link',
  linkApply: 'Apply',
  linkNewTab: 'Open in a new tab',
  linkRemove: 'Remove link',
  linkUrl: 'Address',
  loadFailed: 'The editor could not be loaded.',
  maxItems: 'There can be no more than %s entries.',
  moreElements: 'More elements',
  move: 'Move',
  moveDown: 'Move down',
  moveUp: 'Move up',
  nextArea: 'Go to the next area of the editor',
  notDropped: '%s was not added. Let go where a line shows its new place.',
  nothingFound: 'No element found.',
  nothingToRedo: 'There is nothing to redo.',
  nothingToUndo: 'There is nothing to undo.',
  notNumber: 'Enter a whole number from %s to %s.',
  notSaved: 'Not saved',
  numberList: 'Numbered list',
  ownValue: 'Different from here',
  page: 'Page',
  pageContent: 'On this page',
  pageSettings: 'Page settings',
  paragraph: 'Paragraph',
  paragraphStyle: 'Paragraph style',
  paste: 'Paste',
  path: 'Position on the page',
  phone: 'Phone',
  pickColor: 'Choose a colour',
  quote: 'Quote',
  redo: 'Redo',
  redone: 'Redone',
  sameAsSmaller: 'Same as smaller screens',
  save: 'Save',
  saveChanged: 'Saved. The site has removed formatting that you are not allowed to use.',
  saved: 'Saved',
  saveFailed: 'The page could not be saved. Your changes are still here.',
  saving: 'Saving…',
  screenFrom: 'From %s px',
  search: 'Search',
  selectElement: 'Select an element on the page to change it. Double-click a text to write on the page.',
  selectParent: 'Select the element around it',
  settings: 'Settings',
  shortcuts: 'Keyboard shortcuts',
  shortcutsHelp: 'While you type, the keys for elements belong to the text.',
  showElement: 'Show element',
  siteColor: 'Colour of the site',
  tablet: 'Tablet',
  unavailableElement:
    '%s is not available, because its add-on is missing, disabled, or does not fit what was saved. It is kept, but visitors do not see it.',
  unavailableHelp: 'You can move or delete this element, but not change it.',
  undo: 'Undo',
  undone: 'Undone',
  unsafeUrl:
    'Use an address on this site, or one that starts with https, http, mailto or tel. It must not contain spaces.',
  unsaved: 'Changes not saved',
  unsavedQuestion: 'This page has changes that are not saved.',
  unsavedTitle: 'Save your changes?',
  viewPage: 'View page',
  write: 'Write in the element',
  writingOnPage: 'You are writing on the page. Press Esc when you have finished.',
} as const;

export type TextKey = keyof typeof TEXTS;

export type Translate = (key: TextKey, ...values: string[]) => string;

export interface Problem {
  /** Where the problem is, for example /root/0/props/level. */
  path: string;
  message: string;
}

export type SaveResult =
  /** The page as it was stored. The CMS may have removed formatting. */
  { ok: true; page: Page } | { ok: false; message: string; problems: Problem[] };

/** The styles of the website, so that the preview looks like the public page. */
export interface CanvasStyles {
  /** HTML for the head: links to style sheets, and style tags. The CMS must trust it. */
  head: string;
  htmlAttributes: Record<string, string>;
  bodyAttributes: Record<string, string>;
  /** Classes of the element around the page. */
  rootClass: string;
}

/** What the editor needs from the CMS around it. */
export interface Host {
  translate: Translate;
  /** Never throws. If the page could not be saved, the editor keeps it. */
  save(page: Page): Promise<SaveResult>;
  canvasStyles(): Promise<CanvasStyles>;
  close(): void;
  openSettings?(): void;
  /** The address of the public page, if visitors can see it. */
  viewUrl?: string;
}
