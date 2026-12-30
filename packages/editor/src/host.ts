/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Page } from './page';

/** Every text of the editor. A CMS translates them; %s stands for a value. */
export const TEXTS = {
  addElement: 'Add %s',
  addedElement: '%s added',
  allScreens: 'All screens',
  bold: 'Bold',
  bulletList: 'Bulleted list',
  canvas: 'Page preview',
  close: 'Close',
  confirmClose: 'You have changes that are not saved. Close anyway?',
  content: 'Inside this element',
  delete: 'Delete',
  deletedElement: '%s deleted',
  desktop: 'Desktop',
  device: 'Preview size',
  duplicate: 'Duplicate',
  elements: 'Elements',
  elementsHelp: 'Drag an element onto the page, or press it to add it after the selected one.',
  emptyElement: '%s: no text yet',
  emptyPage: 'This page is empty. Add a section to start.',
  editor: 'Page editor',
  heading: 'Heading %s',
  invalidColor: 'Enter a colour with six digits, such as #0b6b61.',
  italic: 'Italic',
  largerScreens: 'Different on larger screens',
  link: 'Link',
  linkApply: 'Apply',
  linkNewTab: 'Open in a new tab',
  linkRemove: 'Remove link',
  linkUrl: 'Address',
  loadFailed: 'The editor could not be loaded.',
  maxItems: 'There can be no more than %s entries.',
  move: 'Move',
  moveDown: 'Move down',
  moveUp: 'Move up',
  notNumber: 'Enter a whole number from %s to %s.',
  notSaved: 'Not saved',
  numberList: 'Numbered list',
  ownValue: 'Different from here',
  page: 'Page',
  pageSettings: 'Page settings',
  pageContent: 'On this page',
  paragraph: 'Paragraph',
  paragraphStyle: 'Paragraph style',
  path: 'Position on the page',
  phone: 'Phone',
  pickColor: 'Choose a colour',
  quote: 'Quote',
  sameAsSmaller: 'Same as smaller screens',
  save: 'Save',
  saveChanged: 'Saved. The site has removed formatting that you are not allowed to use.',
  saveFailed: 'The page could not be saved. Your changes are still here.',
  saved: 'Saved',
  saving: 'Saving…',
  screenFrom: 'From %s px',
  selectElement: 'Select an element on the page to change it.',
  settings: 'Settings',
  showElement: 'Show element',
  siteColor: 'Colour of the site',
  tablet: 'Tablet',
  unavailableElement:
    '%s is not available, because its add-on is missing, disabled, or does not fit what was saved. It is kept, but visitors do not see it.',
  unavailableHelp: 'You can move or delete this element, but not change it.',
  unsafeUrl:
    'Use an address on this site, or one that starts with https, http, mailto or tel. It must not contain spaces.',
  unsaved: 'Changes not saved',
  viewPage: 'View page',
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
