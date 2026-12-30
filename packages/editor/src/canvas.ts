/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Component, Editor } from 'grapesjs';
import grapesjs from 'grapesjs';
import { COMPONENT_TYPE, toComponents } from './adapter';
import { arrangeRoot, isAllowed, PLACEHOLDER, registerElement, SLOT } from './canvas-element';
import type { CanvasStyles, Translate } from './host';
import type { Page } from './page';
import { escape } from './rich-text';
import type { Elements } from './schema';

/** Width of the preview in px. Bootstrap's sizes begin at 576, 768, 992, 1200 and 1400. */
export const DEVICES = { desktop: 1280, tablet: 768, phone: 375 } as const;

export type Device = keyof typeof DEVICES;

/**
 * What only the editor shows: places that are still empty, and elements that visitors do not see. Buttons and fields
 * inside an element do nothing here, so a click on them selects the element.
 */
const CANVAS_CSS = `
  [data-gjs-type="wrapper"] { min-height: 90vh; }
  [${SLOT}]:empty { min-height: 4rem; outline: 1px dashed #6b7280; outline-offset: -2px; }
  [data-gjs-type="${COMPONENT_TYPE}"] :is(button, input, label, summary) { pointer-events: none; }
  [${PLACEHOLDER}] {
    display: inline-block; padding: .5rem .75rem; border: 1px dashed #6b7280;
    background: #f3f4f6; color: #374151; font: 14px/1.4 system-ui, sans-serif;
  }
`;

/**
 * Starts GrapesJS with nothing but its canvas: no panels, no storage, no shortcuts, and no contact with other servers.
 */
export function startCanvas(
  container: HTMLElement,
  page: Page,
  elements: Elements,
  styles: CanvasStyles,
  translate: Translate,
): Promise<Editor> {
  const custom = { custom: true };
  const editor = grapesjs.init({
    container,
    width: 'auto',
    height: '100%',
    plugins: [(instance: Editor) => registerElement(instance, elements, translate)],

    // By default, GrapesJS reports its use to its makers and loads icons from a CDN.
    telemetry: false,
    cssIcons: '',

    storageManager: false,
    showDevices: false,
    showOffsets: false,
    multipleSelection: false,
    panels: { defaults: [] },
    keymaps: { defaults: {} },
    blockManager: custom,
    layerManager: custom,
    selectorManager: custom,
    styleManager: custom,
    traitManager: custom,
    assetManager: custom,
    protectedCss: '',
    canvasCss: CANVAS_CSS,
    canvas: { frameContent: frameContent(styles), frameStyle: '', allowExternalDrop: false },
    deviceManager: {
      default: 'desktop',
      devices: Object.entries(DEVICES).map(([id, width]) => ({ id, name: id, width: `${width}px` })),
    },
    i18n: { messagesAdd: { en: { canvas: { frameTitle: translate('canvas') } } }, locale: 'en', detectLocale: false },
  });

  return new Promise((resolve) => {
    editor.onReady(() => {
      const wrapper = editor.getWrapper() as Component;
      const accepts = (source: Component, target: Component) => isAllowed(source, target, elements);

      wrapper.set({ droppable: accepts, hoverable: false, selectable: false, highlightable: false } as never);
      wrapper.components().on('add remove reset', () => arrangeRoot(wrapper));

      if (styles.rootClass !== '') {
        wrapper.addClass(styles.rootClass.split(' '));
      }

      show(editor, page, elements);

      // GrapesJS empties the head of the frame, so the styles can only be added now. They change the size of everything,
      // and the frames that GrapesJS draws around elements have to follow.
      const { head } = editor.Canvas.getDocument() as Document;
      head.append(head.ownerDocument.importNode(fragment(styles.head), true));
      head.querySelectorAll('link').forEach((link) => link.addEventListener('load', () => editor.refresh()));

      // Tab moves through links on the page, which is of no use here. The settings panel is the way for keyboards.
      editor.Canvas.getFrameEl().tabIndex = -1;
      resolve(editor);
    });
  });
}

/** Replaces the whole page in the canvas. */
export function show(editor: Editor, page: Page, elements: Elements): void {
  (editor.getWrapper() as Component).components().reset(toComponents(page, elements) as never);
}

/**
 * Makes the preview fit into the window without changing its real width, so that the right screen size applies.
 */
export function fit(editor: Editor, container: HTMLElement): void {
  const frame = editor.Canvas.getFrames()[0];
  const width = DEVICES[(editor.getDevice() as Device) || 'desktop'];
  const { clientWidth, clientHeight } = container;

  if (frame === undefined || clientWidth === 0 || clientHeight === 0) {
    return;
  }

  const scale = Math.min(1, clientWidth / width);
  frame.set({ width: `${width}px`, height: `${Math.floor(clientHeight / scale)}px` });
  editor.Canvas.fitViewport({ zoom: scale * 100 });
  editor.refresh();
}

function fragment(html: string): DocumentFragment {
  const template = document.createElement('template');
  template.innerHTML = html;

  return template.content;
}

function frameContent({ htmlAttributes, bodyAttributes }: CanvasStyles): string {
  const write = (attributes: Record<string, string>) =>
    Object.entries(attributes)
      .map(([name, value]) => ` ${name}="${escape(value)}"`)
      .join('');

  return `<!DOCTYPE html><html${write(htmlAttributes)}><head></head><body${write(bodyAttributes)}></body></html>`;
}
