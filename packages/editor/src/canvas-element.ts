/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Component, Editor } from 'grapesjs';
import { childrenOf, COMPONENT_TYPE, contentOf, isElement } from './adapter';
import type { Elements } from './schema';
import type { Rendered, Slot } from './template';
import { TemplateRenderer } from './template';
import type { Translate } from './host';

/** Marks what only the editor shows. Visitors never get it. */
export const PLACEHOLDER = 'data-sfpb-placeholder';
/** Marks the place inside an element where other elements go. */
export const SLOT = 'data-sfpb-slot';

/** The parts of the GrapesJS component view that are used here. */
interface View {
  el: HTMLElement;
  model: Component;
  modelOpt: { temporary?: boolean };
  rendered: Rendered | null;
  slot: Slot | null;
  childrenView?: unknown;
  reset(): void;
  renderChildren(): void;
  renderAttributes(): void;
  arrange(): void;
  postRender(): void;
  listenTo(target: unknown, events: string, callback: () => void): void;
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
  return unavailable === null ? elements.allows(typeOf(target), type) : typeOf(target) === typeOf(source.parent());
}

/** The type of the element, or null for the page itself. */
function typeOf(component: Component | undefined): string | null {
  return isElement(component) ? contentOf(component).type : null;
}

/**
 * Teaches GrapesJS to show our elements. GrapesJS moves and selects them; what they look like comes from their
 * template, as on the public page.
 */
export function registerElement(editor: Editor, elements: Elements, translate: Translate): void {
  const templates = new TemplateRenderer(elements.schema);
  const parent = editor.Components.getType('default')?.view as unknown as ViewClass;

  const accepts = (source: Component, target: Component) => isAllowed(source, target, elements);

  const render = (view: View): Rendered | null => {
    const { id, type, props, unavailable } = contentOf(view.model);
    const definition = elements.get(type);

    return unavailable !== null || definition === undefined ? null : templates.render(document, definition, props, id);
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
          button(
            'delete',
            'tlb-delete',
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
        this.listenTo(this.model, 'change:node', () => this.reset());
      },

      render(this: View) {
        this.rendered = render(this);
        this.el.replaceChildren(...(this.rendered?.element.childNodes ?? []));
        this.slot = this.rendered?.slot ?? null;

        // The element itself was made by GrapesJS, so the one from the template is only its model.
        if (this.slot !== null && this.slot.parent === this.rendered?.element) {
          this.slot.parent = this.el;
        }

        this.renderAttributes();

        if (this.modelOpt.temporary) {
          return this;
        }

        if (this.rendered === null) {
          this.el.setAttribute(PLACEHOLDER, '');
          this.el.textContent = placeholderText(this.model, elements, translate);
        } else if (this.slot !== null) {
          this.slot.parent.setAttribute(SLOT, '');
          this.renderChildren();
        }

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
      },
    } as never,
  });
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
    id: `sfpb-${id}`,
    command,
    attributes: { title },
    label: `<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="${path}"/></svg>`,
  };
}
