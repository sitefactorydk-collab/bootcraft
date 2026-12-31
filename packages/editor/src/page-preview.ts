/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { frameContent } from './canvas';
import { h } from './dom';
import type { CanvasStyles, StoredPage } from './host';
import { cleaned, onlyOwnFiles } from './raw-html';

/** The width in px that the page is shown in, before it is made smaller. */
const WIDTH = 1280;

/**
 * Shows what visitors would get, to look at and not to use. No script runs in it, and nothing is loaded from other
 * websites: see rawFrame(), which this follows.
 */
export class PagePreview {
  readonly element: HTMLElement;
  private readonly frame: HTMLIFrameElement;
  private readonly ready: Promise<void>;

  constructor(
    title: string,
    private readonly styles: CanvasStyles,
  ) {
    this.frame = h('iframe', { sandbox: 'allow-same-origin', title });
    this.frame.srcdoc = frameContent(styles, `${onlyOwnFiles()}${styles.head}`);
    this.ready = new Promise((resolve) => this.frame.addEventListener('load', () => resolve(), { once: true }));
    this.element = h('div', { class: 'bootcraft-preview' }, this.frame);

    new ResizeObserver(() => {
      const { clientWidth, clientHeight } = this.element;
      const scale = Math.min(1, clientWidth / WIDTH) || 1;
      this.frame.style.cssText =
        `width:${Math.max(WIDTH, clientWidth)}px;` + `height:${clientHeight / scale}px;transform:scale(${scale})`;
    }).observe(this.element);
  }

  async show(stored: Pick<StoredPage, 'html' | 'css'> | null): Promise<void> {
    await this.ready;
    const page = this.frame.contentDocument;

    // The dialog was closed in the meantime.
    if (page === null) {
      return;
    }

    const root = page.createElement('div');
    root.className = this.styles.rootClass;
    // Links and buttons in it do nothing.
    root.inert = true;
    root.innerHTML = cleaned(stored?.html ?? '');
    // After the style sheets of the website, as on the public page.
    const style = page.createElement('style');
    style.textContent = stored?.css ?? '';
    page.body.replaceChildren(style, root);
    // So that the keyboard can scroll it.
    page.body.tabIndex = 0;
    page.documentElement.scrollTop = 0;
  }
}
