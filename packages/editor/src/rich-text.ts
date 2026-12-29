/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Schema } from './schema';

/**
 * Cleans formatted text by the same rules as RichText.php. This keeps the preview right and what is typed valid;
 * it does not replace the check on the server.
 */
export class RichText {
  private readonly allowed: Map<string, string[]>;
  private readonly dropped: Set<string>;
  private readonly url: RegExp;

  constructor(private readonly schema: Schema) {
    this.allowed = new Map(schema.richText.allowed);
    this.dropped = new Set(schema.richText.dropped);
    this.url = new RegExp(schema.url.pattern);
  }

  isSafeUrl(url: string): boolean {
    return new TextEncoder().encode(url).length <= this.schema.url.maxLength && this.url.test(url);
  }

  clean(html: string): string {
    return /^[ \t\n\r\0\v]*$/.test(html) ? '' : this.children(parse(html), false);
  }

  isEmpty(html: string): boolean {
    return /^[ \t\n\v\f\r\u00a0]*$/.test(parse(this.clean(html)).textContent ?? '');
  }

  private children(parent: Node, insideLink: boolean): string {
    let html = '';

    for (const node of parent.childNodes) {
      if (node.nodeType === Node.ELEMENT_NODE) {
        html += this.element(node as Element, insideLink);
      } else if (node.nodeType === Node.TEXT_NODE) {
        html += escape((node as Text).data);
      }
    }

    return html;
  }

  private element(element: Element, insideLink: boolean): string {
    const tag = element.localName;

    if (!this.allowed.has(tag)) {
      return this.dropped.has(tag) ? '' : this.children(element, insideLink);
    }

    if (tag === 'a' && insideLink) {
      return this.children(element, true);
    }

    if (tag === 'br') {
      return '<br>';
    }

    return `<${tag}${this.attributes(element, tag)}>${this.children(element, insideLink || tag === 'a')}</${tag}>`;
  }

  private attributes(element: Element, tag: string): string {
    return [...element.attributes]
      .map(({ name, value }) => (this.allowed.get(tag)?.includes(name) ? this.attribute(name, value) : ''))
      .join('');
  }

  private attribute(name: string, value: string): string {
    if (name === 'target') {
      return value === '_blank' ? ' target="_blank" rel="noopener"' : '';
    }

    const isValid = name === 'href' ? this.isSafeUrl(value) : name === 'start' && /^-?\d{1,6}$/.test(value);

    return isValid ? ` ${name}="${escape(value)}"` : '';
  }
}

/** Parses without running or loading anything. */
export function parse(html: string): HTMLElement {
  return new DOMParser().parseFromString(`<!DOCTYPE html><body>${html}`, 'text/html').body;
}

/** The same as htmlspecialchars() in PHP, so that both write a text alike. */
export function escape(text: string): string {
  const entities: Record<string, string> = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' };

  return text.replace(/[&<>"']/g, (character) => entities[character] ?? character);
}
