/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/**
 * What EditorSchema.php sends: the element definitions and the rules of the page format.
 */
export interface Schema {
  schemaVersion: number;
  /** Types that may stand at the top level of a page. */
  root: string[];
  breakpoints: string[];
  voidTags: string[];
  url: { pattern: string; maxLength: number };
  richText: { allowed: [string, string[]][]; dropped: string[]; blocks: string[]; paragraphs: string[] };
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
  settings: Setting[];
  template: TemplateNode;
}

export interface Option {
  value: string | number;
  title: string;
}

export interface Setting {
  name: string;
  type: 'text' | 'richText' | 'integer' | 'boolean' | 'choice' | 'link';
  title: string;
  description: string;
  control: string;
  responsive: boolean;
  default: unknown;
  maxLength?: number;
  min?: number;
  max?: number;
  options?: Option[];
}

export interface Condition {
  setting: string;
  is?: unknown;
  isNot?: unknown;
}

export type ClassEntry =
  | string
  | {
      setting?: string;
      class?: string;
      map?: Record<string, string>;
      if?: Condition;
      omitBase?: unknown;
    };

export interface Mapped {
  setting: string;
  map?: Record<string, string>;
}

/** See docs/element-definitions.md. PHP has checked every template before it gets here. */
export interface TemplateNode {
  if?: Condition;
  text?: string;
  richText?: string;
  slot?: string;
  tag?: string | { setting: string; map: Record<string, string> };
  link?: string;
  classes?: ClassEntry[];
  attributes?: Record<string, string | Mapped>;
  content?: TemplateNode[];
}

export interface Link {
  url: string;
  newTab: boolean;
}

export type Props = Record<string, unknown>;

/** Finds definitions, and answers what may go where. */
export class Elements {
  private readonly byType: Map<string, Definition>;

  constructor(readonly schema: Schema) {
    const all = new Map(schema.elements.map((definition) => [definition.type, definition]));
    const layout = [...schema.root];

    // From the outside to the inside: section, row, column. This is also the order in the element list.
    for (const type of layout) {
      layout.push(...(all.get(type)?.children ?? []).filter((child) => all.has(child) && !layout.includes(child)));
    }

    this.byType = new Map([...layout, ...all.keys()].map((type) => [type, all.get(type) as Definition]));
  }

  get(type: string): Definition | undefined {
    return this.byType.get(type);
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
