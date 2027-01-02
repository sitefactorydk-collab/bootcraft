/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Page } from './page';
import type { Design } from './schema';

/** Every text of the editor. A CMS translates them; %s stands for a value. */
export const TEXTS = {
  addedElement: '%s added',
  addColumn: 'Add column',
  addedStored: '%s added to the page',
  addElement: 'Add %s',
  addRow: 'Add row',
  addToPage: 'Add to page',
  allScreens: 'All screens',
  bold: 'Bold',
  bulletList: 'Bulleted list',
  cancel: 'Cancel',
  cannotAddStored:
    'This cannot be added here. It contains an element that is not available, or raw HTML that you may not use.',
  cannotChoose: 'The media manager did not answer. You can type the address of the file.',
  cannotCopy: 'This cannot be copied, because it contains an element that is not available.',
  cannotCopyHtml: 'This cannot be copied, because it contains raw HTML, and you do not have the permission for it.',
  cannotPaste: 'There is nothing to paste that fits here.',
  canvas: 'Page preview',
  cell: 'Row %s, column %s',
  chooseCaptions: 'Choose captions',
  chooseField: 'Choose a field',
  chooseImage: 'Choose image',
  chooseVideo: 'Choose video',
  close: 'Close',
  colorsAndFonts: 'Colours and fonts',
  conflictHelp:
    'Your changes are still here. If you show the other version, Undo brings yours back. If you replace it, the changes of the other person disappear from the page.',
  conflictOpen:
    '%s has been working on this page since %s. You can save when it is closed there. Until then, your changes stay in this window.',
  conflictOpenTitle: 'Somebody else is working on this page',
  conflictSaved: '%s saved this page on %s, after you had opened it. Your version was not saved.',
  conflictTitle: 'This page has been changed in the meantime',
  content: 'Inside this element',
  contentElements: 'Content',
  copied: '%s copied',
  copy: 'Copy',
  currentVersion: '%s (saved last)',
  cut: 'Cut',
  delete: 'Delete',
  deleteColumn: 'Delete column',
  deletedColor: 'Deleted colour',
  deletedElement: '%s deleted',
  deletedFont: 'Deleted font',
  deleteRow: 'Delete row',
  deleteStored: 'Delete from the library',
  deleteStoredSure: 'Press again to delete it for good',
  designHelp:
    'For the whole website. A change reaches every page at once, also published ones. If you delete a colour or font, elements that use it get that of the template.',
  designSaved: 'Colours and fonts saved',
  desktop: 'Desktop',
  device: 'Preview size',
  discard: 'Discard changes',
  duplicate: 'Duplicate',
  editor: 'Page editor',
  elements: 'Elements',
  elementsFound: '%s found',
  elementsHelp: 'Drag an element onto the page, or press it to add it after the selected one.',
  emptyElement: '%s: nothing to show yet',
  emptyPage: 'This page is empty. Drag an element here, or press one in the list.',
  emptyPlace: '%s: empty',
  fieldMissing: '%s (not available)',
  fileAddress: 'Address of the file',
  globalColor: 'Global colour',
  hasValues: '%s (has values)',
  heading: 'Heading %s',
  hiddenHere: '%s (hidden at this size)',
  htmlLocked:
    'You do not have the permission for raw HTML. You can move this element, change its style or delete it, but not change its settings.',
  htmlNothing:
    'Raw HTML: nothing to see in the preview. Scripts, and anything from other websites, only work on the page.',
  htmlPreview: 'Preview of raw HTML',
  imageUnknown: 'This image cannot be loaded. Check the address.',
  invalidColor: 'Enter a colour with six digits, such as #0b6b61.',
  invalidVideo: 'Enter the address of a video on YouTube or Vimeo.',
  italic: 'Italic',
  keepEditing: 'Keep editing',
  keyAlt: 'Alt',
  keyCtrl: 'Ctrl',
  keyDelete: 'Delete',
  keyDown: 'Down arrow',
  keyEscape: 'Esc',
  keyShift: 'Shift',
  keyUp: 'Up arrow',
  laptop: 'Laptop',
  largePhone: 'Large phone',
  largerScreens: 'Different on larger screens',
  largerValue: 'Different from %s px.',
  layers: 'Layers',
  layersHelp: 'Everything on the page. Drag an element to move it.',
  layoutElements: 'Layout',
  libraryHelp: 'What you add becomes a copy. You can change it freely, and later changes here do not reach it.',
  link: 'Link',
  linkApply: 'Apply',
  linkNewTab: 'Open in a new tab',
  linkRemove: 'Remove link',
  linkUrl: 'Address',
  loadFailed: 'The editor could not be loaded.',
  loading: 'Loading…',
  maxItems: 'There can be no more than %s entries.',
  moreElements: 'More elements',
  move: 'Move',
  moveColumnBack: 'Move column back',
  moveColumnOn: 'Move column on',
  moveDown: 'Move down',
  moveRowDown: 'Move row down',
  moveRowUp: 'Move row up',
  moveUp: 'Move up',
  nameOfSection: 'Name',
  nextArea: 'Go to the next area of the editor',
  noIcon: 'No icon',
  noFields: 'There are no custom fields for this article yet.',
  chooseMenu: 'Choose a menu',
  menuMissing: '%s (not available)',
  noMenus: 'This website has no menus yet.',
  noFieldsHere: 'Custom fields can only be shown in articles.',
  noPlace: 'The page around this could not be shown, so you only see the content. Check the position in the settings.',
  noFonts: 'There are no global fonts yet. They are added under Colours and fonts.',
  noSections: 'There are no saved sections yet. Select a section on a page, and choose Save to library.',
  notDropped: '%s was not added. Let go where a line shows its new place.',
  nothingFound: 'No element found.',
  nothingToRedo: 'There is nothing to redo.',
  nothingToUndo: 'There is nothing to undo.',
  notNumber: 'Enter a whole number from %s to %s.',
  notSaved: 'Not saved',
  notSet: 'Not set',
  noVersions: 'There are no versions yet. From now on, one is kept every time the page is saved.',
  numberList: 'Numbered list',
  openLibrary: 'Saved sections and templates',
  ownColor: 'Own colour',
  ownValue: 'Different from here',
  page: 'Page',
  pageContent: 'On this page',
  pageSettings: 'Page settings',
  pageTemplates: 'Page templates',
  paragraph: 'Paragraph',
  paragraphStyle: 'Paragraph style',
  paste: 'Paste',
  path: 'Position on the page',
  phone: 'Phone',
  pickColor: 'Choose a colour',
  preview: 'Preview',
  quote: 'Quote',
  redo: 'Redo',
  redone: 'Redone',
  removeFile: 'Remove',
  replaceOther: 'Replace it with mine',
  restore: 'Restore this version',
  restored: 'Version of %s restored. Save to keep it, or undo.',
  sameAsSmaller: 'Same as smaller screens',
  save: 'Save',
  saveChanged: 'Saved. The site has removed formatting that you are not allowed to use.',
  saved: 'Saved',
  savedSections: 'Saved sections',
  saveFailed: 'The page could not be saved. Your changes are still here.',
  saveSection: 'Save to library',
  saveSectionHelp: 'Everybody who works on pages can then add this section to other pages.',
  saving: 'Saving…',
  screenFrom: 'From %s px',
  screenSize: '%s (%s px)',
  search: 'Search',
  searchIcon: 'Search for an icon',
  sectionDeleted: '%s deleted from the library',
  sectionSaved: '%s saved to the library',
  selectElement: 'Select an element on the page to change it. Double-click a text to write on the page.',
  selectParent: 'Select the element around it',
  settings: 'Settings',
  shortcuts: 'Keyboard shortcuts',
  shortcutsHelp: 'While you type, the keys for elements belong to the text.',
  showElement: 'Show element',
  showOther: 'Show the other version',
  siteColor: 'Colour of the site',
  somebody: 'Somebody',
  startWithTemplate: 'Start with a template',
  style: 'Style',
  styleScreen: 'Screen size',
  styleScreenHelp: 'Values apply from this size upwards.',
  tableFull: 'Not everything fits. A table can have %s rows and %s columns.',
  tablet: 'Tablet',
  unavailableElement:
    '%s is not available, because its add-on is missing, disabled, or does not fit what was saved. It is kept, but visitors do not see it.',
  unavailableHelp: 'You can move or delete this element, but not change it.',
  undo: 'Undo',
  undone: 'Undone',
  unsafeUrl:
    'Use an address on this site, or one that starts with https, http, mailto or tel. It must not contain spaces.',
  unsafeFile: 'Use the address of a file on this site, without spaces, such as images/file.jpg.',
  unsafeImage:
    'Use an address on this site, such as images/photo.jpg, or one that starts with https. It must not contain spaces.',
  unsaved: 'Changes not saved',
  unsavedQuestion: 'This page has changes that are not saved.',
  unsavedTitle: 'Save your changes?',
  useFile: 'Use this file',
  versions: 'Versions',
  versionsHelp: 'A restored version is put into the editor. Visitors see it when you save.',
  versionsOff: 'Versions are switched off in the options of the page builder, so no new ones are kept.',
  viewPage: 'View page',
  wide: 'Large desktop',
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
  | { ok: true; page: Page; revision: string }
  /** With a conflict, nothing is wrong with the page, but somebody else has saved it or is working on it. */
  | { ok: false; message: string; problems: Problem[]; conflict?: Conflict };

/** What the editor can show of a page that it has not opened: another version, a saved section or a template. */
export interface StoredPage {
  page: Page;
  /** The ids of elements that cannot be used as they were saved. */
  unavailable: string[];
  /** What visitors would get, and the CSS for its styles. */
  html: string;
  css: string;
}

export interface Conflict {
  /** Name of the other person. It can be empty. */
  by: string;
  /** When that person has saved or opened the page, in ISO 8601. */
  date: string;
  /** Whether that person is working on it now. Then nobody else can save. */
  isOpen: boolean;
  /** The revision of what is stored now. */
  revision: string;
  /** What is stored now, or null if it is damaged. */
  stored: StoredPage | null;
}

export interface Version {
  id: string;
  date: string;
  by: string;
  /** Whether it is what is stored now. */
  isCurrent: boolean;
}

/**
 * The versions of this page that the CMS has kept.
 *
 * Every method throws an error with a message for the user if it fails.
 */
export interface Versions {
  /** The newest first. "isOn" says whether new ones are kept. */
  list(): Promise<{ isOn: boolean; versions: Version[] }>;
  read(id: string): Promise<StoredPage>;
}

export interface SavedSection {
  id: string;
  title: string;
  date: string;
  by: string;
  mayDelete: boolean;
}

export interface PageTemplate {
  id: string;
  title: string;
  description: string;
}

/** What can be added to any page. Every method throws an error with a message for the user if it fails. */
export interface Library {
  list(): Promise<{ sections: SavedSection[]; templates: PageTemplate[] }>;
  readSection(id: string): Promise<StoredPage>;
  readTemplate(id: string): Promise<StoredPage>;
  removeSection(id: string): Promise<void>;
  /**
   * Left out if the user may not save sections.
   *
   * @param page A page with nothing but the section.
   */
  addSection?(title: string, page: Page): Promise<void>;
}

export type DesignResult =
  /** The colours and fonts as they were stored, and as CSS variables. */
  { ok: true; design: Design; css: string } | { ok: false; message: string; problems: Problem[] };

/** The styles of the website, so that the preview looks like the public page. */
export interface CanvasStyles {
  /** HTML for the head: links to style sheets, and style tags. The CMS must trust it. */
  head: string;
  htmlAttributes: Record<string, string>;
  bodyAttributes: Record<string, string>;
  /** Classes of the element around the page. */
  rootClass: string;
  /**
   * For what is only a part of a page, such as a header: the HTML of a real page around it. An element with the
   * attribute "data-bootcraft-place" is where it belongs. The editor takes out everything that could do something.
   */
  around?: string;
  /** Whether there should be a page around it, but the CMS has found none. */
  isAlone?: boolean;
}

export type MediaKind = 'image' | 'video' | 'captions';

/** The files of the website. */
export interface MediaLibrary {
  /** The address as this window can load it. A stored one, such as images/a.jpg, belongs to the public website. */
  url(address: string): string;
  /** The address as it is stored: without the part that is the same for the whole website. */
  shorten(address: string): string;
  /**
   * Lets the user choose a file. Left out if the user may not see the files.
   *
   * @returns The address as it is stored, or null if the user has not chosen anything.
   * @throws If the file could not be found out.
   */
  choose?(kind: MediaKind, title: string): Promise<string | null>;
}

/** A custom field that the CMS keeps for what is being edited. */
export interface FieldValue {
  name: string;
  title: string;
  /** What visitors get, without and with the label. Empty if the field has no value. */
  html: string;
  labelled: string;
}

export interface MenuEntry {
  title: string;
  /** As visitors get it. Empty for an entry that only holds others, or is only text. */
  url: string;
  isCurrent: boolean;
  /** Whether the page belongs to it, or to an entry below it. */
  isActive: boolean;
  newTab: boolean;
  entries: MenuEntry[];
}

/** The menus of the website. */
export interface Navigation {
  /** The address of the home page. */
  home: string;
  /** Those that can be chosen, with the entries that visitors see. */
  menus: { name: string; title: string; entries: MenuEntry[] }[];
}

/** A form of the CMS: where it is sent, and what the CMS calls its fields. */
export interface SiteForm {
  action: string;
  /** Otherwise, the fields are in the address. */
  isPost: boolean;
  /** Our name of a field => that of the CMS. */
  fields: Record<string, string>;
  hidden: Record<string, string>;
}

export interface LanguageLink {
  /** The language in itself, such as "Dansk". */
  title: string;
  /** A short form of it, such as "DA". */
  code: string;
  /** For browsers, such as "da-DK". */
  tag: string;
  url: string;
  isCurrent: boolean;
  /** Whether it is written from right to left. */
  isRtl: boolean;
}

/** What the website offers its guests besides pages and menus: searching, logging in, and other languages. */
export interface VisitorTools {
  /** Those that guests can use, by our names: "search" and "login". */
  forms: Record<string, SiteForm>;
  /** Empty if there is only one. */
  languages: LanguageLink[];
  /** The addresses of pages that belong to logging in. */
  pages: Record<string, string>;
  /** Words from the language files of the CMS, in the language of the visitors. */
  texts: Record<string, string>;
}

export const NO_TOOLS: VisitorTools = { forms: {}, languages: [], pages: {}, texts: {} };

/** What the editor needs from the CMS around it. */
export interface Host {
  translate: Translate;
  /**
   * Never throws. If the page could not be saved, the editor keeps it.
   *
   * @param revision What the user has seen last. If the CMS has something else by now, it must not save the page, but
   *                 answer with a conflict. So nobody overwrites the work of somebody else without knowing it.
   */
  save(page: Page, revision: string): Promise<SaveResult>;
  /** Left out if the CMS keeps no versions. */
  versions?: Versions;
  library?: Library;
  /** Saves the global colours and fonts. Left out if the user may not change them. Never throws. */
  saveDesign?(design: Design): Promise<DesignResult>;
  canvasStyles(): Promise<CanvasStyles>;
  /** Without it, the editor uses every address as it is, and nothing can be chosen. */
  media?: MediaLibrary;
  /** Left out if what is being edited cannot have custom fields. */
  fields?: FieldValue[];
  /** Left out if the CMS has no menus. */
  navigation?: Navigation;
  /** Left out if the CMS has none of them. */
  tools?: VisitorTools;
  close(): void;
  openSettings?(): void;
  /** The address of the public page, if visitors can see it. */
  viewUrl?: string;
}
