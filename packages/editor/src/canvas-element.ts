/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Component, Editor } from 'grapesjs';
import type { Content } from './adapter';
import { childrenOf, COMPONENT_TYPE, contentOf, isElement } from './adapter';
import type { ResolveMedia } from './media';
import type { Elements } from './schema';
import type { Place, Rendered, Slot, Spot } from './template';
import { FIRST, TemplateRenderer } from './template';
import type { Translate } from './host';

/** Marks what only the editor shows. Visitors never get it. */
export const PLACEHOLDER = 'data-bootcraft-placeholder';
/** Marks the place inside an element where other elements go. */
export const SLOT = 'data-bootcraft-slot';

/** Marks the label of an element, such as the tab of a panel, and holds the id of the element. */
export const LABEL = 'data-bootcraft-label';
/** Marks elements in which something is selected, so that a closed item or window is open. */
export const OPEN = 'data-bootcraft-open';

/** The parts of the GrapesJS component view that are used here. */
interface View {
  el: HTMLElement;
  model: Component;
  modelOpt: { temporary?: boolean };
  rendered: Rendered | null;
  slot: Slot | null;
  labels: Slot | null;
  place: Place | undefined;
  spots: Spot[];
  childrenView?: unknown;
  reset(): void;
  renderChildren(): void;
  renderAttributes(): void;
  arrange(): void;
  showLabels(): void;
  postRender(): void;
  listenTo(target: unknown, events: string, callback: (...values: never[]) => void): void;
}

interface ViewClass {
  prototype: View & { renderAttributes: (...rest: unknown[]) => void };
}

/**
 * Whether an element may be put into another one, or into the page itself.
 */
export function isAllowed(source: Component, target: Component, elements: Elements): boolean {
  if (!isElement(source) || (isElement(target) && contentOf(target).unavailable !== null)) {
    return false;
  }

  const { type, unavailable } = contentOf(source);

  // Where an element that is not available may stand is not known. The server accepts the kind of place it had.
  if (unavailable !== null) {
    return typeOf(target) === typeOf(source.parent());
  }

  // The editor puts a section around what is dropped onto the page itself. A column could then leave its row by
  // accident, so it may only start an empty page.
  return (
    elements.allows(typeOf(target), type) ||
    (!isElement(target) && (elements.allows('section', type) || childrenOf(target).length === 0))
  );
}

/** The places in the preview that show the text of a setting. */
export function spotsOf(component: Component): Spot[] {
  return (component.getView() as unknown as View | undefined)?.spots ?? [];
}

/** Draws the element again, without anything that writing in the preview has left there. */
export function redraw(component: Component): void {
  (component.getView() as unknown as View | undefined)?.reset();
}

/** For every element with several tabs or slides, the one that somebody worked on last. */
const current = new WeakMap<Component, Component>();

/** The elements in which something is selected. */
const opened = new WeakSet<Component>();

const viewOf = (component: Component) => component.getView() as unknown as View | undefined;

function placeOf(component: Component): Place {
  const parent = component.parent();

  if (parent === undefined) {
    return FIRST;
  }

  const all = childrenOf(parent).filter((child) => contentOf(child).unavailable === null);
  const chosen = current.get(parent);

  return {
    parent: isElement(parent) ? contentOf(parent).id : null,
    position: Math.max(0, all.indexOf(component)),
    isCurrent: component === (chosen !== undefined && all.includes(chosen) ? chosen : all[0]),
  };
}

/**
 * Shows an element that visitors do not see at the beginning, because it is in another tab, a closed item or a window.
 * Nothing of this is saved. What was opened before is closed again, but tabs and slides stay.
 */
export function reveal(component: Component | undefined, wrapper: Component): void {
  const chain = component === undefined ? [] : [component, ...component.parents()].filter(isElement);

  for (const element of wrapper.getEl()?.querySelectorAll(`[${OPEN}]`) ?? []) {
    element.removeAttribute(OPEN);
  }

  wrapper.onAll((inner) => void opened.delete(inner));

  // From the outside to the inside, because the outer ones are drawn again together with what is inside.
  for (const element of chain.reverse()) {
    const parent = element.parent() as Component;
    opened.add(element);

    if (current.get(parent) !== element && contentOf(element).unavailable === null) {
      current.set(parent, element);
      viewOf(parent)?.showLabels?.();
    }

    element.getEl()?.setAttribute(OPEN, '');
  }
}

/** The type of the element, or null for the page itself. */
function typeOf(component: Component | undefined): string | null {
  return isElement(component) ? contentOf(component).type : null;
}

/**
 * Teaches GrapesJS to show our elements. GrapesJS moves and selects them; what they look like comes from their
 * template, as on the public page.
 */
export function registerElement(
  editor: Editor,
  elements: Elements,
  translate: Translate,
  resolveMedia: ResolveMedia,
  head: string,
): void {
  const raw = { head, nothing: translate('htmlNothing'), title: translate('htmlPreview') };
  const { schema, fields, navigation, tools } = elements;
  const templates = new TemplateRenderer(schema, resolveMedia, raw, fields, navigation, tools);
  const parent = editor.Components.getType('default')?.view as unknown as ViewClass;

  const accepts = (source: Component, target: Component) => isAllowed(source, target, elements);

  const render = (view: View): Rendered | null => {
    const { id, type, props, styles, unavailable } = contentOf(view.model);
    const definition = elements.get(type);
    view.place = placeOf(view.model);

    return unavailable !== null || definition === undefined
      ? null
      : templates.render(document, definition, props, id, styles, view.place);
  };

  const labelOf = (component: Component): Element | null => {
    const { id, type, props, unavailable } = contentOf(component);
    const definition = elements.get(type);

    if (unavailable !== null || definition === undefined) {
      return null;
    }

    const label = templates.label(document, definition, props, id, placeOf(component));
    label?.setAttribute(LABEL, id);

    return label;
  };

  editor.Components.addType(COMPONENT_TYPE, {
    // Elements come from our page format only, never from HTML that GrapesJS finds somewhere.
    isComponent: () => false,

    model: {
      defaults: {
        node: null,
        draggable: accepts,
        droppable: accepts,
        copyable: false,
        editable: false,
        stylable: false,
        traits: [],
        toolbar: [
          button(
            'move',
            'tlb-move',
            translate('move'),
            'M8 1l3 3H9v3h3V5l3 3-3 3V9H9v3h2l-3 3-3-3h2V9H4v2L1 8l3-3v2h3V4H5z',
          ),
          button('parent', 'bootcraft:selectParent', translate('selectParent'), 'M8 2l5 5h-3v6H6V7H3z'),
          button(
            'duplicate',
            'bootcraft:duplicate',
            translate('duplicate'),
            'M2 2h9v2H4v7H2zM5 5h9v9H5zM9 7v2H7v1h2v2h1v-2h2V9h-2V7z',
          ),
          button(
            'delete',
            'bootcraft:delete',
            translate('delete'),
            'M6 1h4l1 1h3v2H2V2h3zM3 5h10l-1 10H4zM6 7v6h1V7zM9 7v6h1V7z',
          ),
        ],
      },
    },

    view: {
      tagName(this: View) {
        this.rendered = render(this);

        return this.rendered?.element.localName ?? 'div';
      },

      init(this: View) {
        this.listenTo(this.model, 'change:node', (_model: unknown, node: Content, options?: { writing?: boolean }) => {
          const before = this.model.previous('node') as Content | null;
          // Then only the style sheet is different. Drawing everything inside again would take long, for example
          // while somebody drags in the colour picker.
          const isOnlyStyle = before?.props === node.props && namesOf(before) === namesOf(node);

          // The preview already shows what somebody writes there, and the cursor must stay.
          if (options?.writing !== true && !isOnlyStyle) {
            this.reset();
            const parent = this.model.parent();

            if (isElement(parent)) {
              viewOf(parent)?.showLabels();
            }
          }
        });
      },

      render(this: View) {
        this.rendered = render(this);
        this.el.replaceChildren(...(this.rendered?.element.childNodes ?? []));
        this.slot = this.rendered?.slot ?? null;

        this.labels = this.rendered?.labels ?? null;

        // The element itself was made by GrapesJS, so the one from the template is only its model.
        for (const slot of [this.slot, this.labels]) {
          if (slot !== null && slot.parent === this.rendered?.element) {
            slot.parent = this.el;
          }
        }

        this.spots = (this.rendered?.spots ?? []).map((spot) => ({
          ...spot,
          parent: spot.parent === this.rendered?.element ? this.el : spot.parent,
        }));

        this.renderAttributes();

        if (this.modelOpt.temporary) {
          return this;
        }

        if (this.rendered === null) {
          this.el.setAttribute(PLACEHOLDER, '');
          this.el.textContent = placeholderText(this.model, elements, translate);
        } else if (this.slot !== null) {
          this.slot.parent.setAttribute(
            SLOT,
            translate('emptyPlace', elements.get(contentOf(this.model).type)?.title ?? ''),
          );
          this.renderChildren();
        }

        this.el.toggleAttribute(OPEN, opened.has(this.model));
        this.postRender();

        return this;
      },

      renderAttributes(this: View, ...rest: unknown[]) {
        parent.prototype.renderAttributes.apply(this, rest);

        for (const { name, value } of this.rendered?.element.attributes ?? []) {
          if (name === 'class') {
            this.el.classList.add(...value.split(' '));
          } else {
            this.el.setAttribute(name, value);
          }
        }
      },

      getChildrenContainer(this: View) {
        return this.slot?.parent ?? this.el;
      },

      // GrapesJS would empty the element here.
      updateContent() {},

      renderChildren(this: View) {
        const isFirst = this.childrenView === undefined;
        parent.prototype.renderChildren.apply(this);
        this.arrange();

        // GrapesJS adds its own listeners in the line above, so by now they have run already.
        if (isFirst) {
          this.listenTo(this.model.components(), 'add remove reset', () => this.arrange());
        }
      },

      /**
       * Puts the elements in order, with a line break between them as on the public page. Browsers show it as a space,
       * for example between two buttons.
       */
      arrange(this: View) {
        if (this.slot === null) {
          return;
        }

        const views = childrenOf(this.model).map((child) => child.getEl());
        arrange(
          this.slot.parent,
          this.slot.anchor,
          views.filter((el) => el !== undefined),
        );
        this.showLabels();
      },

      /** Draws the labels of the elements inside, and those elements again whose place is another one now. */
      showLabels(this: View) {
        if (this.labels === null) {
          return;
        }

        const { parent: el, anchor } = this.labels;
        const children = childrenOf(this.model);

        for (const child of children) {
          const view = viewOf(child);
          const { position, isCurrent } = placeOf(child);

          if (view?.place !== undefined && (view.place.position !== position || view.place.isCurrent !== isCurrent)) {
            view.reset();
          }
        }

        el.querySelectorAll(`:scope > [${LABEL}]`).forEach((label) => label.remove());

        for (const label of children.map(labelOf)) {
          if (label !== null) {
            el.insertBefore(label, anchor);
          }
        }
      },
    } as never,
  });
}

function namesOf({ styles = {} }: Content): string {
  return Object.keys(styles).sort().join();
}

/** The same for the top level of the page. */
export function arrangeRoot(wrapper: Component): void {
  const el = wrapper.getEl();
  const elements = childrenOf(wrapper).map((child) => child.getEl());

  if (el !== undefined) {
    arrange(
      el,
      null,
      elements.filter((child) => child !== undefined),
    );
  }
}

const separators = new WeakSet<Node>();

function arrange(parent: Element, anchor: Node | null, elements: Element[]): void {
  for (const node of [...parent.childNodes]) {
    if (separators.has(node)) {
      node.remove();
    }
  }

  elements.forEach((element, i) => {
    if (i > 0) {
      const separator = parent.ownerDocument.createTextNode('\n');
      separators.add(separator);
      parent.insertBefore(separator, anchor);
    }

    parent.insertBefore(element, anchor);
  });
}

function placeholderText(component: Component, elements: Elements, translate: Translate): string {
  const { type, unavailable } = contentOf(component);

  return unavailable === null
    ? translate('emptyElement', elements.get(type)?.title ?? type)
    : translate('unavailableElement', type);
}

function button(id: string, command: string, title: string, path: string) {
  return {
    id: `bootcraft-${id}`,
    command,
    attributes: { title },
    label: `<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="${path}"/></svg>`,
  };
}
