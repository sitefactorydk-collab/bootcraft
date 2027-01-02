/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { FieldValue, MenuEntry, Navigation, VisitorTools } from './host';
import { NO_TOOLS } from './host';
import { languageList } from './languages';
import { menuList } from './menu';
import { withoutPasswords } from './passwords';
import type { RawContext } from './raw-html';
import { rawFrame } from './raw-html';
import { parse, RichText } from './rich-text';
import type { ResolveMedia } from './media';
import { asStored, embedPage, embedProvider, mediaAddress } from './media';
import type {
  AttributeValue,
  ClassEntry,
  Condition,
  Definition,
  Link,
  MediaFile,
  Props,
  Schema,
  Setting,
  Styles,
  TemplateNode,
} from './schema';
import { colorCss, StyleClasses } from './styles';

/** Where the elements inside this one go, or their labels: in front of the anchor. */
export interface Slot {
  parent: Element;
  anchor: Comment;
}

/** Where the text of a setting is, so that people can write there. */
export interface Spot {
  setting: string;
  kind: 'text' | 'richText';
  parent: Element;
  nodes: Node[];
}

export interface Rendered {
  element: Element;
  slot: Slot | null;
  labels: Slot | null;
  spots: Spot[];
}

/** Where an element is. Elements that are not available do not count, because visitors do not get them. */
export interface Place {
  /** The id of the element around it. */
  parent: string | null;
  position: number;
  /** For visitors, the first of several tabs or slides. In the editor, the one that somebody works on. */
  isCurrent: boolean;
}

export const FIRST: Place = { parent: null, position: 0, isCurrent: true };

const BASE = 'base';

/** What a template can use at one place: the settings of the element, and inside a loop also those of the entry. */
interface Scope {
  settings: Map<string, Setting>;
  props: Props;
  /** The positions in the loops around, such as "-0-2". */
  loop: string;
  /** The position in the innermost loop, from 0. */
  position: number;
  place: Place;
}

/**
 * Fills in the template of an element for the preview. It must give the same HTML as TemplateRenderer.php;
 * tests/editor/preview.test.ts compares them. The only difference is raw HTML and what custom fields hold, which are in
 * frames.
 */
export class TemplateRenderer {
  private readonly richText: RichText;

  constructor(
    private readonly schema: Schema,
    private readonly resolveMedia: ResolveMedia = asStored,
    private readonly raw: RawContext = { head: '', nothing: '', title: '' },
    private readonly fields: FieldValue[] = [],
    private readonly navigation: Navigation = { home: '', menus: [] },
    private readonly tools: VisitorTools = NO_TOOLS,
  ) {
    this.richText = new RichText(schema);
  }

  /**
   * @param id The id of the element.
   * @returns null if visitors would not see anything of this element.
   */
  render(
    document: Document,
    definition: Definition,
    props: Props,
    id: string,
    styles?: Styles,
    place = FIRST,
  ): Rendered | null {
    const classes = new StyleClasses(this.schema, definition, id, styles);
    const run = this.run(document, id, classes);
    const [element] = run.node(definition.template, scopeOf(definition, props, place));

    if (element !== undefined) {
      withoutPasswords(element as Element);
    }

    return element === undefined
      ? null
      : { element: element as Element, slot: run.slot, labels: run.labels, spots: run.spots };
  }

  private run(document: Document, id: string, styles: StyleClasses): Run {
    const { schema, richText, resolveMedia, raw, fields, navigation, tools } = this;

    return new Run(document, schema, richText, id, styles, resolveMedia, raw, fields, navigation, tools);
  }

  /** What the element around this one shows of it in another place, or null if there is nothing. */
  label(document: Document, definition: Definition, props: Props, id: string, place: Place): Element | null {
    if (definition.label === undefined) {
      return null;
    }

    const classes = new StyleClasses(this.schema, definition, id);
    const run = this.run(document, id, classes);
    const [element] = run.node(definition.label, scopeOf(definition, props, place));

    return (element as Element | undefined) ?? null;
  }
}

const scopeOf = (definition: Definition, props: Props, place: Place): Scope => ({
  settings: byName(definition.settings),
  props,
  loop: '',
  position: 0,
  place,
});

class Run {
  slot: Slot | null = null;
  labels: Slot | null = null;
  readonly spots: Spot[] = [];

  constructor(
    private readonly document: Document,
    private readonly schema: Schema,
    private readonly richText: RichText,
    private readonly id: string,
    private readonly styles: StyleClasses,
    private readonly resolveMedia: ResolveMedia,
    private readonly raw: RawContext,
    private readonly fields: FieldValue[],
    private readonly navigation: Navigation,
    private readonly tools: VisitorTools,
  ) {}

  node(node: TemplateNode, scope: Scope, parent?: Element): Node[] {
    if (node.if !== undefined && !this.applies(node.if, scope)) {
      return [];
    }

    if (node.needs !== undefined && !this.isThere(node.needs)) {
      return [];
    }

    // With a text of its own, it is like any other one, and people can write there.
    if (node.siteText !== undefined && (node.text === undefined || !this.hasText(node.text, scope))) {
      return [this.document.createTextNode(this.tools.texts[node.siteText] ?? '')];
    }

    // The editor shows what guests see.
    if (node.userName === true) {
      return [this.document.createTextNode('')];
    }

    if (node.text !== undefined && scope.settings.get(node.text)?.type === 'embed') {
      return [this.document.createTextNode(embedProvider(String(scope.props[node.text]), this.schema))];
    }

    if (node.text !== undefined) {
      return this.spot('text', node.text, scope, parent, [
        this.document.createTextNode(String(scope.props[node.text])),
      ]);
    }

    if (node.richText !== undefined) {
      const body = parse(this.richText.clean(String(scope.props[node.richText])));

      return this.spot(
        'richText',
        node.richText,
        scope,
        parent,
        [...body.childNodes].map((child) => this.document.importNode(child, true)),
      );
    }

    if (node.icon !== undefined) {
      const icon = iconSvg(this.document, String(scope.props[node.icon]), this.schema);

      return icon === null ? [] : [icon];
    }

    if (node.html !== undefined) {
      return [rawFrame(this.document, String(scope.props[node.html]), this.id, this.raw)];
    }

    if (node.menuList !== undefined) {
      const id = idOf(this.id, 'menu') + scope.loop;

      return [
        menuList(this.document, this.entries(node.menuList, scope), id, scope.props[node.submenus as string] === true),
      ];
    }

    if (node.languageList !== undefined) {
      const { languages, texts } = this.tools;
      const id = idOf(this.id, 'languages') + scope.loop;
      const isShort = scope.props[node.short as string] === true;
      const isButton = node.languageList === 'button';

      return [languageList(this.document, languages, id, isShort, isButton, texts.languages ?? '')];
    }

    if (node.slot !== undefined) {
      const anchor = this.document.createComment('');
      this[node.slot === 'labels' ? 'labels' : 'slot'] = { parent: parent as Element, anchor };

      return [anchor];
    }

    if (node.each !== undefined) {
      const settings = new Map([...scope.settings, ...byName(scope.settings.get(node.each)?.item?.settings ?? [])]);

      return (scope.props[node.each] as Props[]).flatMap((item, i) => {
        const inside = {
          settings,
          props: { ...scope.props, ...item },
          loop: `${scope.loop}-${i}`,
          position: i,
          place: scope.place,
        };

        return (node.content ?? []).flatMap((child) => this.node(child, inside, parent));
      });
    }

    // Without a value, its tag would be an empty box.
    if (node.field !== undefined && this.fieldHtml(node, scope) === '') {
      return [];
    }

    // Nobody needs a button that opens nothing.
    if (node.menu !== undefined && this.entries(node.menu, scope).length === 0) {
      return [];
    }

    // A form that guests cannot use, or a page that the website does not have.
    if ([node.form, node.page].some((name) => name !== undefined && !this.isThere(name))) {
      return [];
    }

    // Without its file, nobody would see more than a broken image.
    return node.source !== undefined && this.address(node.source, scope) === '' ? [] : [this.tag(node, scope)];
  }

  private applies(condition: Condition | Condition[], { settings, props, position, place }: Scope): boolean {
    return applies(condition, settings, props, this.richText, position, place);
  }

  /** Entries of lists are left out: they have no setting of their own that could be changed. */
  private spot(kind: Spot['kind'], setting: string, scope: Scope, parent: Element | undefined, nodes: Node[]): Node[] {
    if (scope.loop === '' && parent !== undefined) {
      this.spots.push({ setting, kind, parent, nodes });
    }

    return nodes;
  }

  private tag(node: TemplateNode, scope: Scope): Element {
    const tag =
      typeof node.tag === 'object' ? mapped(node.tag.map, scope.props[node.tag.setting]) : (node.tag as string);
    const element = this.document.createElement(tag);

    for (const [name, value] of this.attributes(node, scope)) {
      if (value === true) {
        element.setAttribute(name, '');
      } else if (value !== false && (value !== '' || name === 'alt')) {
        element.setAttribute(name, value);
      }
    }

    if (node.field !== undefined) {
      const title = this.fieldOf(node, scope)?.title ?? '';
      const context = { ...this.raw, title, className: element.classList[0] ?? '' };
      element.append(rawFrame(this.document, this.fieldHtml(node, scope), this.id, context));
    } else if (!this.schema.voidTags.includes(tag)) {
      element.append(...(node.form === undefined ? [] : this.hidden(node.form)));
      element.append(...(node.content ?? []).flatMap((child) => this.node(child, scope, element)));
    }

    return element;
  }

  /** Whether the website offers something: a form, one of its fields, a page, or other languages. */
  private isThere(name: string): boolean {
    const { forms, languages, pages } = this.tools;

    return name === 'languages'
      ? languages.length > 0
      : name in forms || this.fieldName(name) !== '' || (pages[name] ?? '') !== '';
  }

  /** What the CMS calls a field of a form. Empty if it has none. */
  private fieldName(name: string): string {
    return Object.values(this.tools.forms).find(({ fields }) => name in fields)?.fields[name] ?? '';
  }

  private hasText(setting: string, scope: Scope): boolean {
    return holdsSomething(scope.props[setting], scope.settings.get(setting), this.richText);
  }

  private hidden(form: string): Element[] {
    return Object.entries(this.tools.forms[form]?.hidden ?? {}).map(([name, value]) => {
      const input = this.document.createElement('input');
      Object.entries({ type: 'hidden', name, value }).forEach(([key, text]) => input.setAttribute(key, text));

      return input;
    });
  }

  private entries(setting: string, scope: Scope): MenuEntry[] {
    return this.navigation.menus.find(({ name }) => name === scope.props[setting])?.entries ?? [];
  }

  private fieldOf(node: TemplateNode, scope: Scope): FieldValue | undefined {
    return this.fields.find(({ name }) => name === scope.props[node.field as string]);
  }

  private fieldHtml(node: TemplateNode, scope: Scope): string {
    const field = this.fieldOf(node, scope);

    return (scope.props[node.fieldLabel as string] === true ? field?.labelled : field?.html)?.trim() ?? '';
  }

  private attributes(node: TemplateNode, scope: Scope): Map<string, string | boolean> {
    const classes = [...(node.classes ?? []).flatMap((entry) => this.classes(entry, scope)), ...this.styles.for(node)];
    const attributes = new Map<string, string | boolean>([['class', [...new Set(classes)].join(' ')]]);

    if (node.tag === 'button') {
      attributes.set('type', node.submit === true ? 'submit' : 'button');
    }

    if (node.form !== undefined) {
      const form = this.tools.forms[node.form];
      attributes.set('action', form?.action ?? '').set('method', form?.isPost === true ? 'post' : 'get');
    }

    if (node.input !== undefined) {
      attributes.set('name', this.fieldName(node.input));
    }

    for (const [name, value] of Object.entries(node.attributes ?? {})) {
      attributes.set(name, this.attribute(name, value, scope));
    }

    attributes.set('style', this.variables(node, scope));

    if (node.source !== undefined) {
      const { width = 0, height = 0 } = scope.props[node.source] as MediaFile;
      attributes.set('src', this.address(node.source, scope));

      if (width > 0 && height > 0) {
        attributes.set('width', String(width)).set('height', String(height));
      }
    }

    if (node.home === true) {
      attributes.set('href', this.navigation.home);
    }

    if (node.page !== undefined) {
      attributes.set('href', this.tools.pages[node.page] ?? '');
    }

    if (node.poster !== undefined) {
      attributes.set('poster', this.address(node.poster, scope));
    }

    const linkType = node.link === undefined ? undefined : scope.settings.get(node.link)?.type;

    if (node.link !== undefined && linkType === 'image') {
      attributes.set('href', this.address(node.link, scope));
    } else if (node.link !== undefined && linkType === 'embed') {
      const href = embedPage(String(scope.props[node.link]), this.schema);
      attributes.set('href', href).set('target', '_blank').set('rel', 'noopener');
    } else if (node.link !== undefined) {
      const link = scope.props[node.link] as Link;

      if (link.url !== '' && this.richText.isSafeUrl(link.url)) {
        attributes.set('href', link.url);

        if (link.newTab) {
          attributes.set('target', '_blank').set('rel', 'noopener');
        }
      }
    }

    return attributes;
  }

  private address(name: string, scope: Scope): string {
    return mediaAddress(scope.props[name], scope.settings.get(name), this.schema, this.resolveMedia);
  }

  private attribute(name: string, value: AttributeValue, scope: Scope): string | boolean {
    if (typeof value !== 'object') {
      return value;
    }

    const { place } = scope;

    if ('id' in value) {
      return value.if !== undefined && !this.applies(value.if, scope) ? '' : idOf(this.id, value.id) + scope.loop;
    }

    if ('siteText' in value) {
      return value.setting !== undefined && this.hasText(value.setting, scope)
        ? String(scope.props[value.setting])
        : (this.tools.texts[value.siteText] ?? '');
    }

    if ('target' in value) {
      return `#${value.of === undefined ? idOf(this.id, value.target) + scope.loop : idOf(place.parent ?? '', value.target)}`;
    }

    if ('place' in value) {
      return String(place.position);
    }

    if ('current' in value) {
      return value.current[place.isCurrent ? 'true' : 'false'];
    }

    const setting = scope.props[value.setting];

    if (this.schema.booleans.includes(name)) {
      return setting === true;
    }

    if (name === 'id') {
      return new RegExp(this.schema.idPattern).test(String(setting)) ? String(setting) : '';
    }

    if (value.map !== undefined) {
      return mapped(value.map, setting);
    }

    return scope.settings.get(value.setting)?.type === 'color' ? colorCss(String(setting)) : String(setting);
  }

  /** Settings as CSS variables. A responsive one gives a variable for every screen size. */
  private variables(node: TemplateNode, scope: Scope): string {
    return Object.entries(node.variables ?? {})
      .flatMap(([name, { setting, unit = '' }]) => {
        const value = scope.props[setting];

        if (scope.settings.get(setting)?.responsive !== true) {
          return [[name, value, unit]];
        }

        let last: unknown;

        return this.schema.breakpoints.map((breakpoint) => {
          last = (value as Record<string, unknown>)[breakpoint] ?? last;

          return [breakpoint === BASE ? name : `${name}-${breakpoint}`, last, unit];
        });
      })
      .filter(([, value]) => /^(#|global:)?[A-Za-z0-9_-]+$/.test(String(value)))
      .map(([name, value, unit]) => `${name}:${colorCss(String(value))}${unit};`)
      .join('');
  }

  private classes(entry: ClassEntry, scope: Scope): string[] {
    if (typeof entry === 'string') {
      return [entry];
    }

    if (entry.if !== undefined && !this.applies(entry.if, scope)) {
      return [];
    }

    if (entry.setting === undefined) {
      return [entry.class as string];
    }

    const value = scope.props[entry.setting];
    const isResponsive = scope.settings.get(entry.setting)?.responsive === true;
    const values = isResponsive ? (value as Record<string, unknown>) : { [BASE]: value };

    // In the fixed order, because the preview also shows settings that have just been changed.
    return this.schema.breakpoints
      .filter((breakpoint) => Object.hasOwn(values, breakpoint))
      .filter((breakpoint) => breakpoint !== BASE || !('omitBase' in entry) || entry.omitBase !== values[BASE])
      .map((breakpoint) => {
        const single = values[breakpoint];
        const pattern = entry.class ?? mapped(entry.map as Record<string, string>, single);

        return pattern
          .replaceAll('{infix}', breakpoint === BASE ? '' : `-${breakpoint}`)
          .replaceAll('{value}', typeof single === 'boolean' ? '' : String(single));
      })
      .filter((name) => name !== '');
  }
}

const idOf = (element: string, name: string) => `bootcraft-${element}-${name}`;

export function byName(settings: Setting[]): Map<string, Setting> {
  return new Map(settings.map((setting) => [setting.name, setting]));
}

/** Whether the "if" of a template or a setting is true. */
export function applies(
  condition: Condition | Condition[],
  settings: Map<string, Setting>,
  props: Props,
  richText: RichText,
  position = 0,
  place = FIRST,
): boolean {
  return [condition].flat().every((single) => singleApplies(single, settings, props, richText, position, place));
}

function singleApplies(
  condition: Condition,
  settings: Map<string, Setting>,
  props: Props,
  richText: RichText,
  position: number,
  place: Place,
): boolean {
  if ('any' in condition) {
    return condition.any.some((single) => applies(single, settings, props, richText, position, place));
  }

  if ('current' in condition) {
    return place.isCurrent === condition.current;
  }

  if ('position' in condition) {
    return (position === 0) === (condition.position === 'first');
  }

  const value = props[condition.setting];

  if ('is' in condition && value !== condition.is) {
    return false;
  }

  if ('isNot' in condition) {
    return value !== condition.isNot;
  }

  if ('is' in condition) {
    return true;
  }

  // Without a comparison, the question is whether the setting holds anything.
  return holdsSomething(value, settings.get(condition.setting), richText) !== 'empty' in condition;
}

function holdsSomething(value: unknown, setting: Setting | undefined, richText: RichText): boolean {
  switch (setting?.type) {
    case 'boolean':
      return value === true;
    case 'link':
      return (value as Link).url !== '';
    case 'image':
    case 'file':
      return (value as MediaFile).src !== '';
    case 'list':
      return (value as Props[]).length > 0;
    case 'richText':
      return !richText.isEmpty(String(value));
    default:
      return /[^ \t\n\r\0\v]/.test(String(value));
  }
}

const SVG = 'http://www.w3.org/2000/svg';

/** An icon in the colour and size of the text around it, or null if there is none with this name. */
export function iconSvg(document: Document, name: string, { icons }: Schema): SVGElement | null {
  const icon = icons.all.find((one) => one.name === name);

  if (icon === undefined) {
    return null;
  }

  const make = (tag: string, attributes: Record<string, string>) => {
    const element = document.createElementNS(SVG, tag) as SVGElement;
    Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));

    return element;
  };
  const svg = make('svg', {
    class: 'bootcraft-icon',
    width: '1em',
    height: '1em',
    viewBox: `0 0 ${icons.size} ${icons.size}`,
    fill: 'currentColor',
    'aria-hidden': 'true',
  });
  svg.append(...icon.paths.map(({ d, evenodd }) => make('path', evenodd ? { d, 'fill-rule': 'evenodd' } : { d })));

  return svg;
}

function mapped(map: Record<string, string>, value: unknown): string {
  return map[String(value)] ?? map['*'] ?? '';
}
