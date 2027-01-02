/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Component, Editor } from 'grapesjs';
import grapesjs from 'grapesjs';
import { childrenOf, COMPONENT_TYPE, contentOf, toComponent, toComponents } from './adapter';
import { arrangeRoot, isAllowed, LABEL, OPEN, PLACEHOLDER, registerElement, SLOT } from './canvas-element';
import type { CanvasStyles, Translate } from './host';
import type { ResolveMedia } from './media';
import { asStored } from './media';
import type { Page, PageNode } from './page';
import { isSame, isUnavailable } from './page';
import { RAW, updateRawFrames } from './raw-html';
import { escape } from './rich-text';
import { hideFloating, surround } from './surroundings';
import { WRITING } from './writing';
import type { Elements } from './schema';

/** Width of the preview in px: one for every screen size, which begin at 576, 768, 992, 1200 and 1400. */
export const DEVICES = { phone: 375, largePhone: 576, tablet: 768, laptop: 992, desktop: 1280, wide: 1400 } as const;

export type Device = keyof typeof DEVICES;

/**
 * What only the editor shows: places that are still empty, and elements that visitors do not see. Buttons, fields
 * and videos inside an element do nothing here, so a click on them selects the element. Labels are the exception: a
 * click on one selects the element that it belongs to.
 *
 * Items and windows of Bootstrap are closed at the beginning. While something in them is selected, they are open, and
 * a window stands in the page, so that nothing is behind it.
 */
const CANVAS_CSS = `
  [data-gjs-type="wrapper"] { min-height: 90vh; }
  [data-bootcraft-place] { outline: 2px dashed #0f9b8a; outline-offset: -2px; }
  [data-bootcraft-place] > [data-gjs-type="wrapper"] { min-height: 4rem; }
  [data-bootcraft-place] > [data-gjs-type="wrapper"]:has(*) { min-height: 0; }
  [${SLOT}]:empty { min-height: 4rem; outline: 1px dashed #6b7280; outline-offset: -2px; }
  [${SLOT}]:empty::before {
    content: attr(${SLOT}); display: grid; place-items: center; min-height: 4rem;
    background: #f3f4f6; color: #374151; font: 14px/1.4 system-ui, sans-serif;
  }
  [${WRITING}] { outline: 2px solid #0b6b61 !important; outline-offset: 3px; cursor: text; }
  [${WRITING}='text'] { white-space: pre-wrap; }
  [data-gjs-type="${COMPONENT_TYPE}"] :is(button, input, label, summary, img, video, iframe) { pointer-events: none; }
  [data-gjs-type="${COMPONENT_TYPE}"] [${LABEL}], [data-gjs-type="${COMPONENT_TYPE}"] [${LABEL}] button {
    pointer-events: auto;
  }
  [${OPEN}] > .collapse { display: block; }
  .fade, .carousel-item { transition: none !important; }
  [${OPEN}]:has(> .modal) { display: block; }
  [${OPEN}] > .modal { display: block; position: static; height: auto; overflow: visible; opacity: 1; }
  [${OPEN}] > .modal > .modal-dialog { height: auto; min-height: 0; margin-block: 1rem; transform: none; }
  [${OPEN}] > .modal .modal-content { max-height: none; }
  iframe[${RAW}] { display: block; width: 100%; border: 0; }
  [${PLACEHOLDER}] {
    display: inline-block; padding: .5rem .75rem; border: 1px dashed #6b7280;
    background: #f3f4f6; color: #374151; font: 14px/1.4 system-ui, sans-serif;
  }
`;

const isSafari = /AppleWebKit/.test(navigator.userAgent) && !/Chrome|Chromium|jsdom/.test(navigator.userAgent);

/**
 * Safari takes a scrollbar off the width that it compares with breakpoints. The preview of a tablet would show the page
 * as on a phone. So the scrollbar is hidden there. The mouse wheel and the keyboard still scroll.
 *
 * This must be there before the page, because the rule does not reach a scrollbar that exists already.
 */
const FRAME_CSS = isSafari ? '::-webkit-scrollbar { width: 0; height: 0 }' : '';

/**
 * After the preview has got another width, Safari does not always apply the rules for it. It does if all style sheets
 * are switched off and on again. Nobody sees that, because nothing is drawn in between.
 */
export function applyBreakpoints(editor: Editor): void {
  if (!isSafari) {
    return;
  }

  const apply = () => {
    const page = editor.Canvas.getDocument();
    const root = page?.documentElement;

    if (page == null || root == null) {
      return;
    }

    const { scrollTop } = root;
    const sheets = [...page.styleSheets].filter(({ disabled }) => !disabled);
    sheets.forEach((sheet) => (sheet.disabled = true));
    root.getBoundingClientRect();
    sheets.forEach((sheet) => (sheet.disabled = false));
    root.scrollTop = scrollTop;
    editor.refresh();
  };

  apply();
  // Once more when the frame has been drawn in its new size.
  requestAnimationFrame(() => setTimeout(apply));
}

/**
 * Starts GrapesJS with nothing but its canvas: no panels, no storage, no shortcuts, and no contact with other servers.
 */
export function startCanvas(
  container: HTMLElement,
  page: Page,
  elements: Elements,
  styles: CanvasStyles,
  translate: Translate,
  resolveMedia: ResolveMedia = asStored,
): Promise<Editor> {
  const custom = { custom: true };
  const editor = grapesjs.init({
    container,
    width: 'auto',
    height: '100%',
    plugins: [(instance: Editor) => registerElement(instance, elements, translate, resolveMedia, styles.head)],

    // By default, GrapesJS reports its use to its makers and loads icons from a CDN.
    telemetry: false,
    cssIcons: '',

    storageManager: false,
    showDevices: false,
    showOffsets: false,
    multipleSelection: false,
    panels: { defaults: [] },
    blockManager: custom,
    layerManager: custom,
    selectorManager: custom,
    styleManager: custom,
    traitManager: custom,
    assetManager: custom,
    protectedCss: '',
    canvasCss: CANVAS_CSS,
    canvas: { frameContent: frameContent(styles), frameStyle: FRAME_CSS, allowExternalDrop: false },
    deviceManager: {
      default: 'desktop',
      devices: Object.entries(DEVICES).map(([id, width]) => ({ id, name: id, width: `${width}px` })),
    },
    i18n: { messagesAdd: { en: { canvas: { frameTitle: translate('canvas') } } }, locale: 'en', detectLocale: false },
  });

  // GrapesJS merges its default shortcuts into every setting, so they cannot be left out there. Its undo would go
  // around our history.
  editor.Keymaps.removeAll();
  editor.UndoManager.stop();

  return new Promise((resolve) => {
    editor.onReady(() => {
      const wrapper = editor.getWrapper() as Component;
      // The space key would move the whole preview, also when it is pressed on a button of the editor. In the text of
      // a link, no space could be written.
      document.removeEventListener('keypress', editor.Canvas.getCanvasView().onKeyPress);

      const accepts = (source: Component, target: Component) => isAllowed(source, target, elements);

      for (const event of ['mousemove', 'dragover'] as const) {
        editor.Canvas.getDocument()?.addEventListener(event, ({ target }) => (underPointer = target as Node), true);
      }

      wrapper.set({ droppable: accepts, hoverable: false, selectable: false, highlightable: false } as never);
      wrapper.components().on('add remove reset', () => arrangeRoot(wrapper));

      show(editor, page, elements);

      // GrapesJS empties the head of the frame, so the styles can only be added now. They change the size of everything,
      // and the frames that GrapesJS draws around elements have to follow.
      const { head } = editor.Canvas.getDocument() as Document;
      head.append(head.ownerDocument.importNode(fragment(styles.head), true));
      // After the base address, which the images of the page need.
      const place = surround(wrapper.getEl() as HTMLElement, styles.around ?? '');

      if (place === null && styles.rootClass !== '') {
        wrapper.addClass(styles.rootClass.split(' '));
      }

      const sheets = [...head.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]')];
      sheets.forEach((link) => link.addEventListener('load', () => editor.refresh()));

      // Tab moves through links on the page, which is of no use here. The settings panel is the way for keyboards.
      editor.Canvas.getFrameEl().tabIndex = -1;
      // Until then, everything moves, and a click could miss what it was meant for.
      void loaded(sheets).then(() => {
        if (place !== null) {
          hideFloating(place.ownerDocument);
          // A footer is far below.
          place.scrollIntoView?.({ block: 'nearest', behavior: 'instant' });
        }

        resolve(editor);
      });
    });
  });
}

/**
 * Shows another state of the page. Only what is different is drawn again, so that nothing flickers or scrolls.
 *
 * @returns The first element that has changed or is new.
 */
export function show(editor: Editor, page: Page, elements: Elements): Component | undefined {
  const wrapper = editor.getWrapper() as Component;
  let changed: Component | undefined;

  if (childrenOf(wrapper).length === 0) {
    wrapper.components().reset(toComponents(page, elements) as never);

    return childrenOf(wrapper)[0];
  }

  const update = (component: Component, node: PageNode): void => {
    // It is the same, or another one would have been made.
    if (contentOf(component).unavailable !== null) {
      return;
    }

    const { children, ...rest } = node;
    const { props, styles, version } = contentOf(component);

    if (
      version !== node.version ||
      (props !== node.props && !isSame(props, node.props)) ||
      (styles !== node.styles && !isSame(styles, node.styles))
    ) {
      changed ??= component;
      component.set({ node: { ...rest, unavailable: null } } as never);
    }

    updateAll(component, children);
  };

  /** Whether the component can become this element. One that is not available here can only stay as it is. */
  const isFor = (component: Component, node: PageNode): boolean => {
    const { type, unavailable } = contentOf(component);

    return (
      type === node.type &&
      (unavailable !== null) === isUnavailable(node, elements) &&
      (unavailable === null || unavailable === node || isSame(unavailable, node))
    );
  };

  const updateAll = (parent: Component, nodes: PageNode[]): void => {
    const wanted = new Map(nodes.map((node) => [node.id, node]));
    const existing = new Map<string, Component>();

    for (const child of childrenOf(parent)) {
      const { id } = contentOf(child);
      const node = wanted.get(id);

      if (node !== undefined && isFor(child, node) && !existing.has(id)) {
        existing.set(id, child);
      } else {
        child.remove();
      }
    }

    nodes.forEach((node, at) => {
      const component = existing.get(node.id);

      if (component === undefined) {
        const [added] = parent.append(toComponent(node, elements) as never, { at });
        changed ??= added;

        return;
      }

      if (component.index() !== at) {
        move(component, parent, at);
        changed ??= component;
      }

      update(component, node);
    });
  };

  updateAll(wrapper, page.root);

  return changed;
}

let underPointer: Node | null = null;

/** The element at the top level of the page that the mouse was over last. */
export function rootUnderPointer(editor: Editor): Component | undefined {
  return childrenOf(editor.getWrapper() as Component).find((child) => child.getEl()?.contains(underPointer) === true);
}

/** Moves an element. "at" is its place after it has been taken away. */
export function move(component: Component, parent: Component, at: number): void {
  // "temporary" tells GrapesJS that the element comes back, so that it keeps it selected.
  (component.parent() as Component).components().remove(component, { temporary: true } as never);
  parent.components().add(component, { at });
}

/**
 * Shows CSS in the preview: the global colours and fonts, or the styles of the page. It stands after the style sheets
 * of the website, as on the public page.
 */
export function setCss(editor: Editor, name: 'design' | 'page', css: string): void {
  const head = editor.Canvas.getDocument()?.head;

  // The editor was taken off the page in the meantime.
  if (head === undefined) {
    return;
  }

  let style = head.querySelector(`style[data-bootcraft-css="${name}"]`);

  if (style === null) {
    style = head.ownerDocument.createElement('style');
    style.setAttribute('data-bootcraft-css', name);
    head.append(style);
  }

  if (style.textContent !== css) {
    style.textContent = css;
    updateRawFrames(head.ownerDocument);
  }
}

/** Whether the element is still somewhere on the page. */
export function isOnPage(editor: Editor, component: Component): boolean {
  return component.parents().includes(editor.getWrapper() as Component);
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

/** GrapesJS ignores clicks for 350 ms after the preview has got another size. */
export const SETTLE_TIME = 400;

/** How long to wait for style sheets in ms. One that does not answer must not block the editor. */
const MAX_WAIT = 5000;

function loaded(sheets: HTMLLinkElement[]): Promise<unknown> {
  const all = sheets.map(
    (sheet) =>
      new Promise((resolve) => {
        sheet.addEventListener('load', resolve);
        sheet.addEventListener('error', resolve);
      }),
  );

  return Promise.race([Promise.all(all), new Promise((resolve) => setTimeout(resolve, MAX_WAIT))]);
}

function fragment(html: string): DocumentFragment {
  const template = document.createElement('template');
  template.innerHTML = html;

  return template.content;
}

export function frameContent({ htmlAttributes, bodyAttributes }: CanvasStyles, head = ''): string {
  const write = (attributes: Record<string, string>) =>
    Object.entries(attributes)
      .map(([name, value]) => ` ${name}="${escape(value)}"`)
      .join('');

  return `<!DOCTYPE html><html${write(htmlAttributes)}><head>${head}</head><body${write(bodyAttributes)}></body></html>`;
}
