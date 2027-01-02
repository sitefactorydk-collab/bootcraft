/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { withoutPasswords } from './passwords';

/** Marks the frame that shows raw HTML in the preview, and holds the HTML. */
export const RAW = 'data-bootcraft-html';

/** A page that is as high as its frame could otherwise grow without end. */
const MAX_HEIGHT = 5000;

/** The last height of every element in px, so that nothing jumps while somebody types. */
const heights = new Map<string, number>();

/** What frames for raw HTML need from the preview around them. */
export interface RawContext {
  /** HTML with the style sheets of the website. */
  head: string;
  /** Shown if the HTML has nothing to see. */
  nothing: string;
  title: string;
  /** A class for everything in the frame, if its look depends on what is around it on the page. */
  className?: string;
}

/**
 * Shows raw HTML in a frame of its own. In the preview itself, it could run scripts with the rights of the person who
 * edits the page.
 *
 * "sandbox" without "allow-scripts" is what protects: no script runs, whether in a tag, an attribute or an address. It
 * also blocks forms and new windows. "allow-same-origin" only lets the editor measure the content. The two must
 * never be allowed together.
 *
 * The policy makes sure that nothing is loaded from other websites. The frame is empty until it applies: Firefox reads
 * ahead, and would load images that stand in the same page before it has seen the policy.
 */
export function rawFrame(document: Document, code: string, id: string, context: RawContext): HTMLIFrameElement {
  const frame = document.createElement('iframe');

  frame.setAttribute(RAW, cleaned(code));
  frame.setAttribute('sandbox', 'allow-same-origin');
  frame.setAttribute('title', context.title);
  frame.setAttribute('tabindex', '-1');
  frame.srcdoc = emptyPage(context.head, context.className);
  frame.style.height = `${heights.get(id) ?? 0}px`;
  frame.addEventListener('load', () => loaded(frame, id, context.nothing));

  return frame;
}

/** What the policy does not cover, such as contacting another server in advance, is taken out. */
export function cleaned(code: string): string {
  // Nothing in a template element is loaded or run.
  const template = document.createElement('template');
  template.innerHTML = code;
  template.content
    .querySelectorAll('meta, base, link:not([rel="stylesheet" i])')
    .forEach((element) => element.remove());

  // Chrome connects to the server of a frame before it asks the policy, which then blocks the frame anyway.
  template.content.querySelectorAll('iframe').forEach((frame) => {
    frame.removeAttribute('src');

    if (frame.srcdoc !== '') {
      frame.srcdoc = cleaned(frame.srcdoc);
    }
  });

  withoutPasswords(template.content);

  return template.innerHTML;
}

/** A tag that lets a page load files only from this website, and no scripts. */
export function onlyOwnFiles(): string {
  const own = location.origin;
  const policy = [
    "default-src 'none'",
    `img-src ${own} data:`,
    `media-src ${own} data:`,
    `font-src ${own} data:`,
    `style-src ${own} 'unsafe-inline'`,
    // The head of the preview has a base address of the website.
    `base-uri ${own}`,
    "form-action 'none'",
  ].join('; ');

  return `<meta http-equiv="Content-Security-Policy" content="${policy}">`;
}

function emptyPage(head: string, className = ''): string {
  return (
    `<!DOCTYPE html><html><head>${onlyOwnFiles()}${head}` +
    '<style>html,body{height:auto!important;min-height:0!important;margin:0!important;padding:0!important;' +
    'background:none!important;overflow:hidden!important}body{display:flow-root!important}</style>' +
    `</head><body class="${className}"></body></html>`
  );
}

function loaded(frame: HTMLIFrameElement, id: string, nothing: string): void {
  const body = frame.contentDocument?.body;

  if (body == null) {
    return;
  }

  // Also after the element was moved, because the frame then starts again.
  body.innerHTML = frame.getAttribute(RAW) ?? '';
  adoptLook(frame);

  if (body.getBoundingClientRect().height < 1) {
    const note = body.ownerDocument.createElement('p');
    note.textContent = nothing;
    note.style.cssText =
      'margin:0;padding:.5rem .75rem;border:1px dashed #6b7280;background:#f3f4f6;color:#374151;font:14px/1.4 system-ui,sans-serif';
    body.append(note);
  }

  new ResizeObserver(() => {
    const height = Math.min(MAX_HEIGHT, Math.ceil(body.getBoundingClientRect().height));
    heights.set(id, height);
    frame.style.height = `${height}px`;
  }).observe(body);
}

/** On the public page, the HTML gets the font and colour from what is around it. */
function adoptLook(frame: HTMLIFrameElement): void {
  const around = frame.parentElement;
  const body = frame.contentDocument?.body;
  const view = frame.ownerDocument.defaultView;

  if (around === null || body == null || view === null) {
    return;
  }

  const look = view.getComputedStyle(around);

  for (const name of ['color', 'font-family', 'font-size', 'font-weight', 'line-height', 'text-align', 'direction']) {
    body.style.setProperty(name, look.getPropertyValue(name));
  }
}

/** After the styles of the page have changed. */
export function updateRawFrames(document: Document): void {
  document.querySelectorAll<HTMLIFrameElement>(`iframe[${RAW}]`).forEach(adoptLook);
}
