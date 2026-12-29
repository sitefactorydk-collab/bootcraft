/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { parse, RichText } from './rich-text';
import type { ClassEntry, Condition, Definition, Link, Props, Schema, Setting, TemplateNode } from './schema';

/** Where the elements inside this one go: in front of the anchor. */
export interface Slot {
  parent: Element;
  anchor: Comment;
}

export interface Rendered {
  element: Element;
  slot: Slot | null;
}

const BASE = 'base';

/**
 * Fills in the template of an element for the preview. It must give the same HTML as TemplateRenderer.php;
 * tests/editor/preview.test.ts compares them.
 */
export class TemplateRenderer {
  private readonly richText: RichText;

  constructor(private readonly schema: Schema) {
    this.richText = new RichText(schema);
  }

  /**
   * @returns null if visitors would not see anything of this element.
   */
  render(document: Document, definition: Definition, props: Props): Rendered | null {
    const settings = new Map(definition.settings.map((setting) => [setting.name, setting]));
    const run = new Run(document, this.schema, this.richText, settings, props);
    const [element] = run.node(definition.template);

    return element === undefined ? null : { element: element as Element, slot: run.slot };
  }
}

class Run {
  slot: Slot | null = null;

  constructor(
    private readonly document: Document,
    private readonly schema: Schema,
    private readonly richText: RichText,
    private readonly settings: Map<string, Setting>,
    private readonly props: Props,
  ) {}

  node(node: TemplateNode, parent?: Element): Node[] {
    if (node.if !== undefined && !this.applies(node.if)) {
      return [];
    }

    if (node.text !== undefined) {
      return [this.document.createTextNode(String(this.props[node.text]))];
    }

    if (node.richText !== undefined) {
      const body = parse(this.richText.clean(String(this.props[node.richText])));

      return [...body.childNodes].map((child) => this.document.importNode(child, true));
    }

    if (node.slot !== undefined) {
      const anchor = this.document.createComment('');
      this.slot = { parent: parent as Element, anchor };

      return [anchor];
    }

    return [this.tag(node)];
  }

  private tag(node: TemplateNode): Element {
    const tag =
      typeof node.tag === 'object' ? mapped(node.tag.map, this.props[node.tag.setting]) : (node.tag as string);
    const element = this.document.createElement(tag);

    for (const [name, value] of this.attributes(node)) {
      if (value !== '') {
        element.setAttribute(name, value);
      }
    }

    if (!this.schema.voidTags.includes(tag)) {
      element.append(...(node.content ?? []).flatMap((child) => this.node(child, element)));
    }

    return element;
  }

  private attributes(node: TemplateNode): Map<string, string> {
    const classes = (node.classes ?? []).flatMap((entry) => this.classes(entry));
    const attributes = new Map([['class', [...new Set(classes)].join(' ')]]);

    for (const [name, value] of Object.entries(node.attributes ?? {})) {
      if (typeof value === 'string') {
        attributes.set(name, value);
      } else {
        const setting = this.props[value.setting];
        attributes.set(name, value.map === undefined ? String(setting) : mapped(value.map, setting));
      }
    }

    if (node.link !== undefined) {
      const link = this.props[node.link] as Link;

      if (link.url !== '' && this.richText.isSafeUrl(link.url)) {
        attributes.set('href', link.url);

        if (link.newTab) {
          attributes.set('target', '_blank').set('rel', 'noopener');
        }
      }
    }

    return attributes;
  }

  private classes(entry: ClassEntry): string[] {
    if (typeof entry === 'string') {
      return [entry];
    }

    if (entry.if !== undefined && !this.applies(entry.if)) {
      return [];
    }

    if (entry.setting === undefined) {
      return [entry.class as string];
    }

    const value = this.props[entry.setting];
    const isResponsive = this.settings.get(entry.setting)?.responsive === true;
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

  private applies(condition: Condition): boolean {
    const value = this.props[condition.setting];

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
    switch (this.settings.get(condition.setting)?.type) {
      case 'boolean':
        return value === true;
      case 'link':
        return (value as Link).url !== '';
      case 'richText':
        return !this.richText.isEmpty(String(value));
      default:
        return /[^ \t\n\r\0\v]/.test(String(value));
    }
  }
}

function mapped(map: Record<string, string>, value: unknown): string {
  return map[String(value)] ?? map['*'] ?? '';
}
