/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { FieldValue, Navigation, VisitorTools } from './host';
import { NO_TOOLS } from './host';

/**
 * What EditorSchema.php sends: the element definitions and the rules of the page format.
 */
export interface Schema {
  schemaVersion: number;
  /** Types that may stand at the top level of a page. */
  root: string[];
  breakpoints: string[];
  /** Where each screen size begins, in px. */
  widths: Record<string, number>;
  voidTags: string[];
  /** Attributes that are there or not. */
  booleans: string[];
  /** What a setting must hold to be used as an id. */
  idPattern: string;
  colorPattern: string;
  url: { pattern: string; maxLength: number };
  /** Which addresses images can have, and which those files that must be on the website itself. */
  media: { pattern: string; sameSite: string };
  /** Videos such as "youtube:…", and the names of the providers. */
  embed: { pattern: string; providers: Record<string, string> };
  richText: { allowed: [string, string[]][]; dropped: string[]; blocks: string[]; paragraphs: string[] };
  /** The icons to choose from, all drawn on a square with sides of the length "size". */
  icons: { size: number; all: Icon[] };
  styles: { groups: Group[]; sets: StyleSet[]; all: Style[] };
  /** The settings of the global colours and fonts. */
  design: Setting[];
  elements: Definition[];
}

export interface Definition {
  type: string;
  version: number;
  title: string;
  description: string;
  group: string;
  /** Types it may contain, and "@group" for a whole group. */
  children: string[];
  /** Groups in the settings panel. Settings without one come first. */
  groups: Group[];
  settings: Setting[];
  /** The names of the styles that it can have. */
  styles: string[];
  template: TemplateNode;
  /** What the element around it shows of this one in another place, such as the tab of a panel. */
  label?: TemplateNode;
}

export interface Icon {
  name: string;
  title: string;
  /** More words for the search. */
  words: string;
  paths: { d: string; evenodd?: true }[];
}

/** Styles that are shown together, such as the four sides. */
export interface StyleSet {
  name: string;
  title: string;
  description: string;
}

/** One thing about the look of an element. See packages/elements/resources/styles.json. */
export interface Style {
  name: string;
  type: 'integer' | 'choice' | 'color' | 'font' | 'image';
  title: string;
  description: string;
  group: string;
  set?: string;
  min?: number;
  max?: number;
  options?: Option[];
  /** A declaration with {value}, or one for each option. */
  css: string | Record<string, string>;
  /** Values of other styles that this one does not work without. */
  needs?: Record<string, StyleValue>;
  /** It belongs to the outermost tag, and counts for each screen size on its own. */
  outer?: boolean;
}

export type StyleValue = string | number;

/** The styles of an element: name -> screen size -> value. */
export type Styles = Record<string, Record<string, StyleValue>>;

/** A global colour or font of the website. Pages refer to it as "global:" and its id. */
export interface DesignEntry {
  id: string;
  title: string;
  [name: string]: string;
}

export interface Design {
  colors: DesignEntry[];
  fonts: DesignEntry[];
}

export interface Group {
  name: string;
  title: string;
}

export interface Option {
  value: string | number;
  title: string;
}

export interface Setting {
  name: string;
  type:
    | 'text'
    | 'richText'
    | 'html'
    | 'integer'
    | 'boolean'
    | 'choice'
    | 'link'
    | 'color'
    | 'image'
    | 'file'
    | 'embed'
    | 'icon'
    | 'field'
    | 'menu'
    | 'list';
  title: string;
  description: string;
  control: string;
  responsive: boolean;
  default: unknown;
  maxLength?: number;
  min?: number;
  max?: number;
  options?: Option[];
  /** For a list: what one entry is called, and its settings. */
  item?: { title: string; settings: Setting[] };
  maxItems?: number;
  /** For a file: what it is. */
  accept?: 'video' | 'captions';
  /** For an image: it must be on the website itself. */
  sameSite?: boolean;
  /** The setting is only shown if this applies. */
  if?: Condition | Condition[];
  group?: string;
}

export type Condition =
  | { setting: string; is?: unknown; isNot?: unknown; empty?: true }
  | { position: 'first' | 'later' }
  | { current: boolean }
  | { any: (Condition | Condition[])[] };

export type ClassEntry =
  | string
  | {
      setting?: string;
      class?: string;
      map?: Record<string, string>;
      if?: Condition | Condition[];
      omitBase?: unknown;
    };

export type AttributeValue =
  | string
  | true
  | { id: string; if?: Condition | Condition[] }
  | { target: string; of?: 'parent' }
  | { place: true }
  | { current: Record<'true' | 'false', string> }
  | { siteText: string; setting?: string }
  | { setting: string; map?: Record<string, string> };

/** See docs/element-definitions.md. PHP has checked every template before it gets here. */
export interface TemplateNode {
  if?: Condition | Condition[];
  text?: string;
  richText?: string;
  /** The setting with the name of an icon. */
  icon?: string;
  /** The setting with raw HTML. */
  html?: string;
  slot?: 'children' | 'labels';
  tag?: string | { setting: string; map: Record<string, string> };
  link?: string;
  /** The setting with the file of an image, a video or its captions. */
  source?: string;
  poster?: string;
  /** The setting with the name of a custom field, and the one that says whether its label is shown. */
  field?: string;
  fieldLabel?: string;
  /** The setting with the name of a menu. Without its entries, the tag is left out. */
  menu?: string;
  /** The list of a menu, and the setting that says whether it has submenus. */
  menuList?: string;
  submenus?: string;
  /** A link to the home page. */
  home?: true;
  /** A form of the CMS, one of its fields, and the button that sends it. */
  form?: string;
  input?: string;
  submit?: true;
  /** A link to a page of the CMS that belongs to logging in. */
  page?: string;
  /** The tag is left out if the website does not offer this. */
  needs?: string;
  /** A word of the CMS. With "text", it is only shown if that setting is empty. */
  siteText?: string;
  /** Empty in the editor, which shows what guests see. */
  userName?: true;
  /** The languages of the website, and the setting that says whether their names are short. */
  languageList?: 'list' | 'button';
  short?: string;
  classes?: ClassEntry[];
  attributes?: Record<string, AttributeValue>;
  variables?: Record<string, { setting: string; unit?: string }>;
  /** This tag gets the styles of the element, instead of the outermost one. */
  styles?: true;
  each?: string;
  content?: TemplateNode[];
}

export interface Link {
  url: string;
  newTab: boolean;
}

/** The value of an image or file setting. Files have no size. */
export interface MediaFile {
  src: string;
  width?: number;
  height?: number;
}

export type Props = Record<string, unknown>;

/** Finds definitions, and answers what may go where. */
export class Elements {
  private readonly byType: Map<string, Definition>;
  /** Sections and what they are divided into, from the outside to the inside. */
  private readonly layout: string[];

  /**
   * @param unavailable The ids of the elements that the server cannot use as they were saved.
   * @param mayUseHtml  Whether the user may add and change raw HTML. The server checks it on every save.
   * @param fields      The custom fields that can be shown, or undefined if there cannot be any here.
   * @param navigation  The menus that can be shown.
   * @param tools       Search, login and languages of the website.
   */
  constructor(
    readonly schema: Schema,
    readonly unavailable: Set<string> = new Set(),
    private readonly mayUseHtml = false,
    readonly fields?: FieldValue[],
    readonly navigation: Navigation = { home: '', menus: [] },
    readonly tools: VisitorTools = NO_TOOLS,
  ) {
    const all = new Map(schema.elements.map((definition) => [definition.type, definition]));
    const layout = [...schema.root];

    // From the outside to the inside: section, row, column. This is also the order in the element list.
    for (const type of layout) {
      layout.push(...(all.get(type)?.children ?? []).filter((child) => all.has(child) && !layout.includes(child)));
    }

    this.layout = layout;
    // Parts of an element, such as the items of an accordion, come right after it.
    const others = [...all.values()].flatMap(({ type, group, children }) =>
      group === 'layout' ? [] : [type, ...children.filter((child) => all.has(child) && !layout.includes(child))],
    );
    this.byType = new Map([...layout, ...others, ...all.keys()].map((type) => [type, all.get(type) as Definition]));
  }

  /** Whether it is a section or something that divides one. */
  isLayout(type: string): boolean {
    return this.layout.includes(type);
  }

  /** The only type that an element can contain, or undefined if there is a choice. */
  partOf(type: string): string | undefined {
    const { children = [] } = this.get(type) ?? {};

    return children.length === 1 && this.byType.has(children[0] as string) ? children[0] : undefined;
  }

  /**
   * What an element needs around it to come closer to the top level of the page: a tab needs tabs, and those a section.
   */
  parentFor(type: string): string {
    if (this.allows('section', type)) {
      return 'section';
    }

    return this.all().find((definition) => definition.children.includes(type))?.type ?? 'section';
  }

  get(type: string): Definition | undefined {
    return this.byType.get(type);
  }

  /** Whether the user may only move, style and delete elements of this type. */
  isLocked(type: string): boolean {
    return !this.mayUseHtml && this.get(type)?.settings.some((setting) => setting.type === 'html') === true;
  }

  /** Whether elements of this type make sense here. Those that are on the page already stay. */
  isOffered(type: string): boolean {
    const needsFields = this.get(type)?.settings.some((setting) => setting.type === 'field') === true;

    return !this.isLocked(type) && (this.fields !== undefined || !needsFields);
  }

  all(): Definition[] {
    return [...this.byType.values()];
  }

  /**
   * @param parent The type around it, or null for the top level of the page.
   */
  allows(parent: string | null, type: string): boolean {
    if (parent === null) {
      return this.schema.root.includes(type);
    }

    const allowed = this.get(parent)?.children ?? [];
    const child = this.get(type);

    return child !== undefined && (allowed.includes(type) || allowed.includes(`@${child.group}`));
  }
}
