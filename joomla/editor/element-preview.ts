/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { readStyles } from './styles';

/** What the review screen of an element sends. */
interface Options {
  canvasUrl: string;
  bootstrapUrl: string;
  /** What visitors would get. The server has escaped it. */
  html: string;
  css: string;
}

declare const Joomla: { getOptions(name: string): Options };

/**
 * Shows an element that nobody has approved yet, in the look of the website. The frame runs no JavaScript, cannot leave
 * the screen, and opens no links.
 */
async function start(container: HTMLElement): Promise<void> {
  const { canvasUrl, bootstrapUrl, html, css } = Joomla.getOptions('com_sfpagebuilder.element-preview');
  const styles = await readStyles(canvasUrl, bootstrapUrl);
  const page = document.implementation.createHTMLDocument();
  const set = (element: HTMLElement, attributes: Record<string, string>) =>
    Object.entries(attributes).forEach(([name, value]) => element.setAttribute(name, value));

  set(page.documentElement, styles.htmlAttributes);
  set(page.body, styles.bodyAttributes);
  page.head.innerHTML = styles.head;

  const own = page.createElement('style');
  own.textContent = css;
  page.head.append(own);

  const root = page.createElement('div');
  root.className = styles.rootClass;
  root.style.padding = '1rem';
  root.innerHTML = html;
  page.body.append(root);

  const frame = document.createElement('iframe');
  // Without "allow-scripts", nothing in it can run. The fonts of the website need the same origin.
  frame.setAttribute('sandbox', 'allow-same-origin');
  frame.title = container.dataset.title ?? '';
  frame.style.cssText = 'display: block; width: 100%; height: 30rem; resize: vertical; border: 0;';
  frame.srcdoc = `<!DOCTYPE html>${page.documentElement.outerHTML}`;
  container.append(frame);
}

const container = document.getElementById('sfpb-element-preview');

if (container !== null) {
  void start(container);
}
