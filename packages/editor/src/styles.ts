/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { ResolveMedia } from './media';
import { asStored, cssAddress, isSafeMedia } from './media';
import type { Page, PageNode } from './page';
import { isUnavailable } from './page';
import type { Definition, Elements, Schema, Style, Styles, StyleValue, TemplateNode } from './schema';

/** What a reference to a global colour or font starts with. Its id follows. */
export const GLOBAL = 'global:';

const BASE = 'base';

/** A colour as CSS understands it. A global one is a variable. */
export function colorCss(value: string): string {
  return value.startsWith(GLOBAL) ? `var(--bootcraft-color-${value.slice(GLOBAL.length)})` : value;
}

function fontCss(value: string): string {
  return `var(--bootcraft-font-${value.slice(GLOBAL.length)})`;
}

const innerClass = (id: string) => `bootcraft-style-${id}`;
const outerClass = (id: string) => `bootcraft-outer-${id}`;

/**
 * The classes that connect an element with its styles. Most styles belong to one tag, which the template can choose. A
 * few, such as visibility, belong to the element as a whole. The same as StyleClasses.php.
 */
export class StyleClasses {
  private readonly inner: string | null;
  private readonly outer: string | null;
  private readonly styled: TemplateNode;

  constructor(
    schema: Schema,
    private readonly definition: Definition,
    id: string,
    styles: Styles = {},
  ) {
    const used = schema.styles.all.filter(({ name }) => name in styles);
    this.inner = used.some(({ outer }) => outer !== true) ? innerClass(id) : null;
    this.outer = used.some(({ outer }) => outer === true) ? outerClass(id) : null;
    this.styled = styledTag(definition.template) ?? definition.template;
  }

  for(node: TemplateNode): string[] {
    return [
      ...(node === this.styled && this.inner !== null ? [this.inner] : []),
      ...(node === this.definition.template && this.outer !== null ? [this.outer] : []),
    ];
  }
}

function styledTag(node: TemplateNode): TemplateNode | undefined {
  if (node.styles === true) {
    return node;
  }

  for (const child of node.content ?? []) {
    const found = styledTag(child);

    if (found !== undefined) {
      return found;
    }
  }

  return undefined;
}

/**
 * The CSS for all styles on the page. It must be exactly what StyleRenderer.php makes; tests/editor/styles.test.ts
 * compares them.
 */
export function pageCss(page: Page, elements: Elements, resolveMedia: ResolveMedia = asStored): string {
  const { breakpoints, widths, styles } = elements.schema;
  const rules = new Map(breakpoints.map((breakpoint) => [breakpoint, { upwards: '', only: '' }]));

  const collect = (nodes: PageNode[]): void => {
    for (const node of nodes) {
      if (isUnavailable(node, elements)) {
        continue;
      }

      const values = node.styles === undefined ? {} : complete(node.styles, styles.all);
      const [inner, outer] = [innerClass(node.id), outerClass(node.id)];

      for (const breakpoint of breakpoints) {
        let [here, only] = ['', ''];

        for (const style of styles.all) {
          const own = values[style.name]?.[breakpoint];

          if (style.outer === true) {
            only += declaration(
              elements.schema,
              style,
              valueAt(values[style.name], breakpoint, breakpoints),
              resolveMedia,
            );
          } else {
            here += declaration(elements.schema, style, own, resolveMedia);
          }
        }

        const rule = rules.get(breakpoint) as { upwards: string; only: string };
        rule.upwards += here === '' ? '' : `.${inner}.${inner}{${here}}`;
        rule.only += only === '' ? '' : `.${outer}.${outer}{${only}}`;
      }

      collect(node.children);
    }
  };

  collect(page.root);

  return breakpoints
    .map((breakpoint, i) => {
      const next = breakpoints[i + 1];
      const from = widths[breakpoint] === 0 ? '' : `(min-width:${widths[breakpoint]}px)`;
      const to = next === undefined ? '' : `(max-width:${(widths[next] as number) - 1}.98px)`;
      const { upwards, only } = rules.get(breakpoint) as { upwards: string; only: string };

      return media(from, upwards) + media([from, to].filter(Boolean).join(' and '), only);
    })
    .join('');
}

function media(condition: string, rules: string): string {
  return condition === '' || rules === '' ? rules : `@media ${condition}{${rules}}`;
}

function declaration(
  schema: Schema,
  { type, css }: Style,
  value: StyleValue | undefined,
  resolveMedia: ResolveMedia,
): string {
  // An address that is not allowed stays in its field, but not even the preview loads it.
  if (value === undefined || value === '' || (type === 'image' && !isSafeMedia(String(value), schema))) {
    return '';
  }

  const text =
    typeof css === 'object'
      ? (css[String(value)] ?? '')
      : css.replace('{value}', () => cssValue(type, String(value), resolveMedia));

  return text === '' ? '' : `${text};`;
}

function cssValue(type: Style['type'], value: string, resolveMedia: ResolveMedia): string {
  switch (type) {
    case 'color':
      return colorCss(value);
    case 'font':
      return fontCss(value);
    case 'image':
      return cssAddress(resolveMedia(value));
    default:
      return value;
  }
}

/** Adds what the styles need to work. A border, for example, is only seen if it has a line. */
function complete(values: Styles, all: Style[]): Styles {
  const completed = { ...values };

  for (const { name, needs = {} } of all) {
    for (const [needed, value] of name in values ? Object.entries(needs) : []) {
      completed[needed] = { [BASE]: value, ...completed[needed] };
    }
  }

  return completed;
}

/** The value that applies on a screen size: its own, or the one of the next smaller size that has one. */
export function valueAt(
  values: Record<string, StyleValue> | undefined,
  breakpoint: string,
  breakpoints: string[],
): StyleValue | undefined {
  return breakpoints
    .slice(0, breakpoints.indexOf(breakpoint) + 1)
    .map((name) => values?.[name])
    .findLast((value) => value !== undefined);
}

/** The screen size that applies to a preview with this width. */
export function breakpointFor(width: number, { breakpoints, widths }: Schema): string {
  return breakpoints.findLast((name) => (widths[name] as number) <= width) ?? BASE;
}

/** The same styles with one value changed. undefined takes it away. */
export function withStyle(
  styles: Styles | undefined,
  name: string,
  breakpoint: string,
  value: StyleValue | undefined,
  { breakpoints, styles: { all } }: Schema,
): Styles | undefined {
  const changed: Styles = {};

  // In the order in which the server stores them.
  for (const style of all) {
    const values = { ...styles?.[style.name], ...(style.name === name ? { [breakpoint]: value } : {}) };
    const own = breakpoints
      .filter((size) => values[size] !== undefined)
      .map((size) => [size, values[size] as StyleValue]);

    if (own.length > 0) {
      changed[style.name] = Object.fromEntries(own);
    }
  }

  return Object.keys(changed).length === 0 ? undefined : changed;
}
