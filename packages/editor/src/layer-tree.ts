/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Component } from 'grapesjs';
import { childrenOf, contentOf } from './adapter';
import { h, uniqueId } from './dom';

export interface TreeHost {
  root(): Component;
  selected(): Component | undefined;
  /** What to call an element, with the beginning of its text. */
  label(component: Component): string;
  select(component: Component): void;
  /** Enter: go to the settings of the element. */
  open(component: Component): void;
  canMove(component: Component, parent: Component): boolean;
  move(component: Component, parent: Component, at: number): void;
}

interface Item {
  component: Component;
  element: HTMLElement;
  name: HTMLElement;
  parent: Item | null;
  children: Item[];
}

interface Drop {
  parent: Component;
  at: number;
}

type Zone = 'before' | 'inside' | 'after';

/**
 * Everything on the page as a tree. The keys are those of the ARIA guide for trees. The element with the focus is also
 * the selected one, so that all shortcuts work here.
 */
export class LayerTree {
  readonly element: HTMLElement;

  private items: Item[] = [];
  private shape: unknown[] = [];
  private readonly closed = new Set<string>();
  private dragged: Component | null = null;
  private typed = '';
  private typedAt = 0;

  constructor(
    label: string,
    private readonly host: TreeHost,
  ) {
    this.element = h('ul', {
      role: 'tree',
      class: 'bootcraft-tree',
      'aria-label': label,
      keydown: (event: KeyboardEvent) => this.onKey(event),
      dragleave: () => this.mark(null),
    });
  }

  render(): void {
    const hadFocus = this.element.contains(document.activeElement);
    const selected = this.host.selected();

    // Whatever is selected must be visible.
    for (
      let parent = selected?.parent();
      parent !== undefined && parent !== this.host.root();
      parent = parent.parent()
    ) {
      this.closed.delete(contentOf(parent).id);
    }

    // Replacing an element takes it away from screen readers and from the Tab key, so that only happens if it must.
    const shape = this.shapeOf(this.host.root());
    const isSame = shape.length === this.shape.length && shape.every((part, i) => part === this.shape[i]);

    if (!isSame) {
      this.shape = shape;
      this.items = [];
      this.element.replaceChildren(...childrenOf(this.host.root()).map((child) => this.item(child, null)));
    }

    const current = this.items.find(({ component }) => component === selected) ?? this.items[0];

    for (const { component, element, name } of this.items) {
      const label = this.host.label(component);

      if (name.textContent !== label) {
        name.textContent = label;
      }

      element.setAttribute('aria-selected', String(component === selected));
      element.tabIndex = element === current?.element ? 0 : -1;
    }

    if (hadFocus) {
      current?.element.focus({ preventScroll: true });
    }

    if (selected !== undefined) {
      current?.element.querySelector('.bootcraft-layer')?.scrollIntoView?.({ block: 'nearest' });
    }
  }

  /** What the tree consists of. If it is the same, only names and the selection can be different. */
  private shapeOf(parent: Component): unknown[] {
    return childrenOf(parent).flatMap((child) => [
      child,
      this.closed.has(contentOf(child).id),
      ...this.shapeOf(child),
      null,
    ]);
  }

  private item(component: Component, parent: Item | null): HTMLElement {
    const { id } = contentOf(component);
    const children = childrenOf(component);
    const isOpen = !this.closed.has(id);
    const label = uniqueId();
    const name = h('span', { id: label, class: 'bootcraft-layer-name' });
    const item: Item = { component, parent, children: [], element: h('li'), name };
    this.items.push(item);
    parent?.children.push(item);

    const row = h(
      'div',
      {
        class: 'bootcraft-layer',
        draggable: 'true',
        click: () => {
          this.host.select(component);
          this.focus(component);
        },
        dblclick: () => this.host.open(component),
        dragstart: (event: DragEvent) => {
          // Firefox needs some data.
          event.dataTransfer?.setData('text', id);
          this.dragged = component;
        },
        dragover: (event: DragEvent) => {
          const zone = this.zone(event, row, component);

          if (zone !== null) {
            event.preventDefault();
          }

          this.mark(zone === null ? null : row, zone ?? undefined);
        },
        drop: (event: DragEvent) => {
          const zone = this.zone(event, row, component);
          const moved = this.dragged;
          event.preventDefault();
          this.mark(null);
          this.dragged = null;

          if (moved !== null && zone !== null) {
            const { parent: target, at } = this.place(component, zone);
            this.host.move(moved, target, at);
          }
        },
        dragend: () => {
          this.dragged = null;
          this.mark(null);
        },
      },
      // The arrow keys do the same.
      children.length === 0
        ? h('span', { class: 'bootcraft-toggle' })
        : h('span', {
            class: 'bootcraft-toggle',
            'data-open': String(isOpen),
            click: (event: MouseEvent) => {
              event.stopPropagation();
              this.toggle(component, !isOpen);
            },
          }),
      name,
    );

    item.element = h(
      'li',
      {
        role: 'treeitem',
        'aria-labelledby': label,
        'aria-expanded': children.length === 0 ? undefined : String(isOpen),
      },
      row,
      children.length === 0
        ? null
        : h('ul', { role: 'group', hidden: !isOpen }, ...children.map((child) => this.item(child, item))),
    );

    return item.element;
  }

  private toggle(component: Component, open: boolean): void {
    const { id } = contentOf(component);

    if (open) {
      this.closed.delete(id);
    } else {
      this.closed.add(id);

      // Otherwise the selected element would be hidden.
      if (this.host.selected()?.parents().includes(component) === true) {
        this.host.select(component);

        return;
      }
    }

    this.render();
  }

  private focus(component: Component): void {
    this.items.find((item) => item.component === component)?.element.focus({ preventScroll: true });
  }

  private onKey(event: KeyboardEvent): void {
    if (event.ctrlKey || event.metaKey || event.altKey) {
      return;
    }

    const visible = this.items.filter(({ element }) => element.parentElement?.closest('[hidden]') === null);
    const at = visible.findIndex(({ element }) => element === event.target);
    const item = visible[at];

    if (item === undefined) {
      return;
    }

    const isOpen = item.element.getAttribute('aria-expanded');
    const go = (to: Item | null | undefined) => {
      if (to != null) {
        this.host.select(to.component);
        this.focus(to.component);
      }
    };
    const keys: Record<string, () => void> = {
      ArrowDown: () => go(visible[at + 1]),
      ArrowUp: () => go(visible[at - 1]),
      Home: () => go(visible[0]),
      End: () => go(visible.at(-1)),
      ArrowRight: () => (isOpen === 'false' ? this.toggle(item.component, true) : go(item.children[0])),
      ArrowLeft: () => (isOpen === 'true' ? this.toggle(item.component, false) : go(item.parent)),
      Enter: () => this.host.open(item.component),
      ' ': () => go(item),
    };
    const action = keys[event.key];

    if (action !== undefined) {
      event.preventDefault();
      action();
    } else if (event.key.length === 1) {
      event.preventDefault();
      go(this.search(visible, at, event.key));
    }
  }

  /** The next element whose name starts with what was typed. */
  private search(visible: Item[], at: number, letter: string): Item | undefined {
    const now = Date.now();
    this.typed = now - this.typedAt > 700 ? letter : this.typed + letter;
    this.typedAt = now;

    const start = this.typed.length === 1 ? at + 1 : at;
    const others = [...visible.slice(start), ...visible.slice(0, start)];

    return others.find(({ component }) =>
      this.host.label(component).toLowerCase().startsWith(this.typed.toLowerCase()),
    );
  }

  /** Where the dragged element would go, or null if it may not go there. */
  private zone(event: DragEvent, row: HTMLElement, target: Component): Zone | null {
    const { top, height } = row.getBoundingClientRect();
    const part = (event.clientY - top) / height;
    const wanted: Zone[] = part < 0.3 ? ['before', 'inside'] : part > 0.7 ? ['after', 'inside'] : ['inside', 'after'];

    return wanted.find((zone) => this.canDrop(this.place(target, zone).parent)) ?? null;
  }

  private canDrop(parent: Component): boolean {
    const { dragged } = this;

    return (
      dragged !== null &&
      parent !== dragged &&
      !parent.parents().includes(dragged) &&
      this.host.canMove(dragged, parent)
    );
  }

  private place(target: Component, zone: Zone): Drop {
    return zone === 'inside'
      ? { parent: target, at: childrenOf(target).length }
      : { parent: target.parent() as Component, at: target.index() + (zone === 'after' ? 1 : 0) };
  }

  private mark(row: HTMLElement | null, zone?: Zone): void {
    this.element.querySelector('[data-drop]')?.removeAttribute('data-drop');
    row?.setAttribute('data-drop', zone ?? '');
  }
}
