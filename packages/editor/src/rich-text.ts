/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Schema } from './schema';

const WHITESPACE = /^[ \t\n\r\f]*$/;

/** A tag around the current place. It is only written when there is something to put into it. */
interface Tag {
  tag: string;
  start: string;
  isBlock: boolean;
  isOpen: boolean;
  used: boolean;
}

/**
 * Cleans formatted text by the same rules as RichText.php, and gives it the same structure. This keeps the preview
 * right and what is typed valid; it does not replace the check on the server.
 */
export class RichText {
  private readonly allowed: Map<string, string[]>;
  private readonly dropped: Set<string>;
  private readonly blocks: Set<string>;
  private readonly paragraphs: Set<string>;
  private readonly url: RegExp;

  private html = '';
  /** Up to the nearest list entry, quote or the text as a whole. */
  private around: Tag[] = [];

  constructor(private readonly schema: Schema) {
    this.allowed = new Map(schema.richText.allowed);
    this.dropped = new Set(schema.richText.dropped);
    this.blocks = new Set(schema.richText.blocks);
    this.paragraphs = new Set(schema.richText.paragraphs);
    this.url = new RegExp(schema.url.pattern);
  }

  isSafeUrl(url: string): boolean {
    return new TextEncoder().encode(url).length <= this.schema.url.maxLength && this.url.test(url);
  }

  clean(html: string): string {
    this.html = '';
    this.around = [];
    this.children(parse(html));

    return WHITESPACE.test(this.html) ? '' : this.html;
  }

  isEmpty(html: string): boolean {
    return /^[ \t\n\v\f\r\u00a0]*$/.test(parse(this.clean(html)).textContent ?? '');
  }

  private children(parent: Node): void {
    parent.childNodes.forEach((node) => this.node(node));
  }

  private node(node: Node): void {
    if (node.nodeType === Node.ELEMENT_NODE) {
      this.element(node as Element);
    } else if (node.nodeType === Node.TEXT_NODE) {
      this.text((node as Text).data);
    }
  }

  private element(element: Element): void {
    const tag = element.localName;

    if (!this.allowed.has(tag)) {
      if (this.paragraphs.has(tag)) {
        this.block(element, 'p', '<p>', false);
      } else if (!this.dropped.has(tag)) {
        this.children(element);
      }

      return;
    }

    if (tag === 'a' && this.around.some((other) => other.tag === 'a')) {
      this.children(element);

      return;
    }

    const start = `<${tag}${this.attributes(element, tag)}>`;

    if (tag === 'br') {
      this.open();
      this.html += '<br>';
    } else if (tag === 'li') {
      // Only reached outside of a list.
      this.block(element, 'p', '<p>', false);
    } else if (this.blocks.has(tag)) {
      this.block(element, tag, start, true);
    } else if (tag === 'blockquote' || tag === 'ul' || tag === 'ol') {
      this.container(element, tag, start);
    } else if (this.around.some((other) => other.tag === tag)) {
      // Bold inside bold means nothing.
      this.children(element);
    } else {
      const inline = { tag, start, isBlock: false, isOpen: false, used: false };
      this.around.push(inline);
      this.children(element);
      this.end([inline]);
      this.around.pop();
    }
  }

  private block(element: Element, tag: string, start: string, keepEmpty: boolean): void {
    const outside = this.interrupt();
    const block = { tag, start, isBlock: true, isOpen: false, used: false };
    this.around.unshift(block);
    this.children(element);
    this.end(this.around);

    if (keepEmpty && !block.used) {
      this.html += `${start}</${tag}>`;
    }

    this.around = outside;
  }

  /** A quote or a list. Formatting around it goes into the lines of text inside. */
  private container(element: Element, tag: string, start: string): void {
    const outside = this.interrupt();
    const before = this.html;
    this.html += start;

    if (tag === 'blockquote') {
      this.children(element);
      this.end(this.around);
    } else {
      this.entries(element);
    }

    this.html = WHITESPACE.test(this.html.slice(before.length + start.length)) ? before : `${this.html}</${tag}>`;
    this.around = outside;
  }

  private entries(list: Element): void {
    const formatting = this.around;

    for (const node of list.childNodes) {
      if (node.nodeType === Node.TEXT_NODE && WHITESPACE.test((node as Text).data)) {
        this.html += (node as Text).data.replaceAll('\r', '\n');
      } else if (node.nodeType === Node.ELEMENT_NODE || node.nodeType === Node.TEXT_NODE) {
        this.around = formatting.map((tag) => ({ ...tag }));
        this.html += '<li>';

        if ((node as Element).localName === 'li') {
          this.children(node);
        } else {
          this.node(node);
        }

        this.end(this.around);
        this.html += '</li>';
      }
    }
  }

  private text(data: string): void {
    const outer = this.around[0];
    const isCode = outer?.tag === 'pre';
    // Browsers read every kind of line break as this one.
    let text = data.replaceAll('\r', '\n');

    if (isCode && !outer.isOpen) {
      // Browsers ignore a line break at the start.
      text = text.replace(/^\n+/, '');

      if (text === '') {
        return;
      }
    } else if (!isCode && WHITESPACE.test(text) && this.around.some((tag) => !tag.isOpen)) {
      // Space alone needs no formatting, and at the start of a block it is not visible.
      this.html += outer?.isBlock === true && !outer.isOpen ? '' : text;

      return;
    }

    this.open();
    this.html += escape(text);
  }

  private open(): void {
    for (const tag of this.around) {
      this.html += tag.isOpen ? '' : tag.start;
      tag.isOpen = tag.used = true;
    }
  }

  private end(tags: Tag[]): void {
    this.html += tags
      .filter((tag) => tag.isOpen)
      .map((tag) => `</${tag.tag}>`)
      .reverse()
      .join('');
  }

  /** Closes everything in front of a block, and leaves only the formatting to continue inside of it. */
  private interrupt(): Tag[] {
    this.end(this.around);

    for (const tag of this.around) {
      tag.isOpen = false;
      tag.used = true;
    }

    const outside = this.around;
    this.around = outside.filter((tag) => !tag.isBlock).map((tag) => ({ ...tag }));

    return outside;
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

/**
 * Text from another program, before it is cleaned. Google Docs puts everything into a <b> that is not bold.
 */
export function fromClipboard(html: string): string {
  const body = parse(html);

  for (const bold of body.querySelectorAll<HTMLElement>('b[style], strong[style]')) {
    if (/^(normal|lighter|[1-5]00)$/.test(bold.style.fontWeight)) {
      bold.replaceWith(...bold.childNodes);
    }
  }

  return body.innerHTML;
}

/** The same as htmlspecialchars() in PHP, so that both write a text alike. */
export function escape(text: string): string {
  const entities: Record<string, string> = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' };

  return text.replace(/[&<>"']/g, (character) => entities[character] ?? character);
}
