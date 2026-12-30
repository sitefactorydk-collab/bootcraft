/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Component, Editor } from 'grapesjs';
import { childrenOf, contentOf, isElement, toComponent, toPage } from './adapter';
import type { Device } from './canvas';
import { DEVICES, fit, show, startCanvas } from './canvas';
import { firstControl, settingsForm } from './controls';
import { h } from './dom';
import type { Host, Problem } from './host';
import type { Page, PageNode } from './page';
import { createForUser, createNode, isSame } from './page';
import { parse, RichText } from './rich-text';
import type { Schema } from './schema';
import { Elements } from './schema';

export interface PageEditor {
  /** The page as it would be saved now. */
  getPage(): Page;
  save(): Promise<void>;
}

/**
 * The full-screen editor: elements on the left, the page in the middle, settings on the right.
 *
 * The option "unavailable" holds the ids of elements that the server cannot use as they were saved.
 */
export async function createEditor(
  container: HTMLElement,
  options: { page: Page; schema: Schema; host: Host; unavailable?: string[] },
): Promise<PageEditor> {
  const elements = new Elements(options.schema, new Set(options.unavailable));
  const shell = new Shell(container, elements, options.host, options.page);
  await shell.start();

  return shell;
}

class Shell implements PageEditor {
  private editor!: Editor;
  private isSaving = false;
  private readonly richText: RichText;

  private readonly canvas = h('div', { class: 'sfpb-canvas' });
  private readonly emptyHint: HTMLElement;
  private readonly status = h('p', { class: 'sfpb-status', role: 'status' });
  private readonly alert = h('div', { class: 'sfpb-alert', role: 'alert' });
  private readonly saveButton: HTMLButtonElement;
  private readonly panel: HTMLElement;

  constructor(
    private readonly container: HTMLElement,
    private readonly elements: Elements,
    private readonly host: Host,
    /** The page as the server has it. */
    private saved: Page,
  ) {
    this.richText = new RichText(elements.schema);
    this.emptyHint = h('p', { class: 'sfpb-empty', hidden: true }, host.translate('emptyPage'));
    this.saveButton = h(
      'button',
      { type: 'button', class: 'sfpb-primary', click: () => void this.save() },
      host.translate('save'),
    );
    this.panel = h('div', { class: 'sfpb-panel' });
  }

  async start(): Promise<void> {
    const { translate } = this.host;

    this.container.classList.add('sfpb');
    // Nothing can be added before the canvas is there.
    this.container.inert = true;
    this.container.replaceChildren(
      this.bar(),
      this.alert,
      h(
        'div',
        { class: 'sfpb-main' },
        h('section', { class: 'sfpb-side', 'aria-label': translate('elements') }, ...this.elementList()),
        h('main', { class: 'sfpb-stage', 'aria-label': translate('canvas') }, this.canvas, this.emptyHint),
        h('section', { class: 'sfpb-side', 'aria-label': translate('settings') }, this.panel),
      ),
    );

    const styles = await this.host.canvasStyles();
    this.editor = await startCanvas(this.canvas, this.saved, this.elements, styles, translate);

    this.editor.on('component:selected component:deselected', () => this.renderPanel());
    this.editor.on('component:add component:remove', () => this.changed());
    // The panel shows where the element is, and that has changed.
    this.editor.on('component:drag:end', () => this.renderPanel());
    new ResizeObserver(() => fit(this.editor, this.canvas)).observe(this.canvas);
    addEventListener('beforeunload', (event) => {
      if (this.isChanged()) {
        event.preventDefault();
      }
    });

    fit(this.editor, this.canvas);
    this.renderPanel();
    this.changed();
    this.container.inert = false;
  }

  getPage(): Page {
    return toPage(this.wrapper, this.elements.schema.schemaVersion);
  }

  async save(): Promise<void> {
    if (this.isSaving) {
      return;
    }

    const { translate } = this.host;
    const sent = this.getPage();

    this.isSaving = true;
    this.saveButton.setAttribute('aria-disabled', 'true');
    this.alert.replaceChildren();
    this.status.textContent = translate('saving');

    const result = await this.host.save(sent);

    this.isSaving = false;
    this.saveButton.removeAttribute('aria-disabled');

    if (!result.ok) {
      this.status.textContent = translate('notSaved');
      this.showProblems(result.message, result.problems, sent);

      return;
    }

    this.saved = result.page;

    // The site may have removed formatting. Show that, unless the user has gone on working in the meantime.
    if (!isSame(result.page, sent) && isSame(this.getPage(), sent)) {
      show(this.editor, result.page, this.elements);
      this.renderPanel();
      this.alert.replaceChildren(h('p', {}, translate('saveChanged')));
    }

    this.status.textContent = translate(this.isChanged() ? 'unsaved' : 'saved');
  }

  private get wrapper(): Component {
    return this.editor.getWrapper() as Component;
  }

  private get selected(): Component | undefined {
    const component = this.editor.getSelected();

    return isElement(component) ? component : undefined;
  }

  private isChanged(): boolean {
    return !isSame(this.getPage(), this.saved);
  }

  private pendingChange = 0;

  private changed(): void {
    // Several events belong to one change, and comparing a large page takes a moment.
    clearTimeout(this.pendingChange);
    this.pendingChange = window.setTimeout(() => {
      this.emptyHint.hidden = childrenOf(this.wrapper).length > 0;

      if (!this.isSaving) {
        const isChanged = this.isChanged();
        const { translate } = this.host;

        if (isChanged) {
          this.status.textContent = translate('unsaved');
        } else if (this.status.textContent === translate('unsaved')) {
          this.status.textContent = '';
        }
      }
    }, 100);
  }

  private bar(): HTMLElement {
    const { host } = this;
    const { translate } = host;
    const leave = (go: () => void) => () => {
      if (!this.isChanged() || confirm(translate('confirmClose'))) {
        this.saved = this.getPage();
        go();
      }
    };
    const button = (text: string, click: () => void) => h('button', { type: 'button', click }, text);

    return h(
      'header',
      { class: 'sfpb-bar' },
      h('h1', {}, translate('editor')),
      this.devices(),
      this.status,
      host.viewUrl === undefined
        ? null
        : h('a', { href: host.viewUrl, target: '_blank', rel: 'noopener' }, translate('viewPage')),
      host.openSettings === undefined
        ? null
        : button(
            translate('pageSettings'),
            leave(() => host.openSettings?.()),
          ),
      button(
        translate('close'),
        leave(() => host.close()),
      ),
      this.saveButton,
    );
  }

  private devices(): HTMLElement {
    const { translate } = this.host;
    const buttons = (Object.keys(DEVICES) as Device[]).map((device) =>
      h(
        'button',
        {
          type: 'button',
          'aria-pressed': String(device === 'desktop'),
          title: `${DEVICES[device]} px`,
          click: (event: Event) => {
            buttons.forEach((button) => button.setAttribute('aria-pressed', String(button === event.currentTarget)));
            this.editor.setDevice(device);
            fit(this.editor, this.canvas);
          },
        },
        translate(device),
      ),
    );

    return h('div', { class: 'sfpb-devices', role: 'group', 'aria-label': translate('device') }, ...buttons);
  }

  private elementList(): HTMLElement[] {
    const { translate } = this.host;

    return [
      h('h2', {}, translate('elements')),
      h('p', { class: 'sfpb-help' }, translate('elementsHelp')),
      h(
        'ul',
        { class: 'sfpb-elements' },
        ...this.elements.all().map(({ type, title, description }) => {
          const add = () => this.add(type);

          // Not a button, because Firefox does not let buttons be dragged.
          const item = h(
            'div',
            {
              role: 'button',
              tabindex: 0,
              draggable: 'true',
              title: description,
              'aria-label': translate('addElement', title),
              'data-type': type,
              click: add,
              keydown: (event: KeyboardEvent) => {
                if (event.key === 'Enter' || event.key === ' ') {
                  event.preventDefault();
                  add();
                }
              },
              dragstart: (event: DragEvent) => this.startDrag(type, event),
              // Nothing was dropped if there is no effect, for example after Escape.
              dragend: (event: DragEvent) => this.editor.Blocks.endDrag(event.dataTransfer?.dropEffect === 'none'),
            },
            title,
          );

          return h('li', {}, item);
        }),
      ),
    ];
  }

  private startDrag(type: string, event: DragEvent): void {
    // Firefox needs some data. GrapesJS uses the block instead.
    event.dataTransfer?.setData('text', type);

    const content = toComponent(createForUser(type, this.elements), this.elements);
    // GrapesJS would keep the content of the last drag, with its id.
    this.editor.Blocks.remove('sfpb-drag');
    const block = this.editor.Blocks.add('sfpb-drag', { label: '', content: content as never, select: true });
    this.editor.Blocks.startDrag(block, event);
  }

  /**
   * Adds a new element next to or inside the selected one. What it needs around it is added too.
   */
  private add(type: string): void {
    let node = createForUser(type, this.elements);
    let place = this.placeFor(node.type);

    if (place === null && !this.elements.allows('section', type)) {
      node = createNode('row', this.elements, {}, [node]);
      place = this.placeFor('row');
    }

    if (place === null) {
      node = createNode('section', this.elements, {}, [node]);
      place = { parent: this.wrapper, at: childrenOf(this.wrapper).length };
    }

    let added = this.insert(node, place);

    // The user asked for this element, not for the section or row that came along.
    while (contentOf(added).type !== type) {
      added = childrenOf(added)[0] as Component;
    }

    this.select(added);
    (firstControl(this.panel) ?? this.panelHeading())?.focus();
    this.status.textContent = this.host.translate('addedElement', this.titleOf(type));
  }

  private insert(node: PageNode, { parent, at }: Place): Component {
    const [component] = parent.append(toComponent(node, this.elements) as never, { at });

    return component as Component;
  }

  private placeFor(type: string): Place | null {
    const sections = childrenOf(this.wrapper);
    let component: Component | undefined = this.selected ?? sections.at(-1);

    if (component !== undefined && this.canContain(component, type)) {
      return { parent: component, at: childrenOf(component).length };
    }

    while (component !== undefined && component !== this.wrapper) {
      const parent: Component | undefined = component.parent();

      if (parent !== undefined && this.canContain(parent, type)) {
        return { parent, at: component.index() + 1 };
      }

      component = parent;
    }

    return this.canContain(this.wrapper, type) ? { parent: this.wrapper, at: sections.length } : null;
  }

  private canContain(parent: Component, type: string): boolean {
    if (!isElement(parent)) {
      return this.elements.allows(null, type);
    }

    return contentOf(parent).unavailable === null && this.elements.allows(contentOf(parent).type, type);
  }

  private showProblems(message: string, problems: Problem[], page: Page): void {
    const { translate } = this.host;

    this.alert.replaceChildren(
      h('p', {}, h('strong', {}, translate('saveFailed')), ` ${message}`),
      h(
        'ul',
        {},
        ...problems.map((problem) => {
          const id = idAt(page, problem.path);
          const button = h('button', { type: 'button', click: () => this.selectId(id) }, translate('showElement'));

          return h('li', {}, `${problem.message} `, id === null ? null : button);
        }),
      ),
    );
  }

  private selectId(id: string | null): void {
    const find = (parent: Component): Component | undefined => {
      for (const child of childrenOf(parent)) {
        const found = contentOf(child).id === id ? child : find(child);

        if (found !== undefined) {
          return found;
        }
      }

      return undefined;
    };

    this.select(find(this.wrapper));
    this.panelHeading()?.focus();
  }

  private select(component: Component | undefined): void {
    this.editor.select(component);
    component?.getView()?.scrollIntoView();
  }

  private titleOf(type: string): string {
    return this.elements.get(type)?.title ?? type;
  }

  private panelHeading(): HTMLElement | null {
    return this.panel.querySelector('h2');
  }

  /**
   * Shows the selected element: where it is, its settings, and what is inside. Every element can be reached and moved
   * from here with the keyboard alone.
   */
  private renderPanel(): void {
    const component = this.selected;
    const { translate } = this.host;

    if (component === undefined) {
      this.panel.replaceChildren(
        h('h2', { tabindex: -1 }, translate('page')),
        h('p', { class: 'sfpb-help' }, translate('selectElement')),
        ...this.contentList(this.wrapper),
      );

      return;
    }

    const { type, unavailable } = contentOf(component);
    const definition = this.elements.get(type);

    this.panel.replaceChildren(
      this.path(component),
      h('h2', { tabindex: -1 }, this.titleOf(type)),
      h(
        'p',
        { class: 'sfpb-help' },
        unavailable === null ? (definition?.description ?? '') : translate('unavailableHelp'),
      ),
      this.actions(component),
      ...(unavailable === null ? this.settings(component) : []),
      ...(definition === undefined || definition.children.length === 0 ? [] : this.contentList(component)),
    );
  }

  /** For every type of element, which groups of settings are open. */
  private readonly openGroups = new Map<string, Map<string, boolean>>();

  private settings(component: Component): HTMLElement[] {
    const { type, props } = contentOf(component);
    const { settings = [], groups = [] } = this.elements.get(type) ?? {};
    const openGroups = this.openGroups.get(type) ?? new Map<string, boolean>();
    this.openGroups.set(type, openGroups);

    const change = (name: string, value: unknown) => {
      const content = contentOf(component);
      component.set({ node: { ...content, props: { ...content.props, [name]: value } } } as never);
      this.editor.refresh({ tools: true });
      this.changed();
    };
    const tools = {
      schema: this.elements.schema,
      richText: this.richText,
      translate: this.host.translate,
      announce: (message: string) => {
        this.status.textContent = message;
      },
    };

    return settingsForm(settings, groups, props, change, tools, openGroups);
  }

  private path(component: Component): HTMLElement {
    const parents = component.parents().filter(isElement).reverse();
    const item = (text: string, target: Component | undefined) =>
      h('li', {}, h('button', { type: 'button', click: () => this.go(target) }, text));

    return h(
      'nav',
      { 'aria-label': this.host.translate('path') },
      h(
        'ol',
        { class: 'sfpb-path' },
        item(this.host.translate('page'), undefined),
        ...parents.map((parent) => item(this.titleOf(contentOf(parent).type), parent)),
      ),
    );
  }

  private actions(component: Component): HTMLElement {
    const { translate } = this.host;
    const parent = component.parent() as Component;
    const index = component.index();
    const move = (by: number) => () => {
      if (index + by < 0 || index + by >= childrenOf(parent).length) {
        return;
      }

      // "temporary" tells GrapesJS that the element comes back, so that it keeps it selected.
      parent.components().remove(component, { temporary: true } as never);
      parent.components().add(component, { at: index + by });
      this.renderPanel();
      this.panel.querySelector<HTMLElement>(`[data-move="${by}"]`)?.focus();
      this.editor.refresh();
    };
    const mover = (by: number, text: string) => {
      const isEnd = index + by < 0 || index + by >= childrenOf(parent).length;

      return h('button', { type: 'button', 'data-move': by, 'aria-disabled': String(isEnd), click: move(by) }, text);
    };
    const remove = () => {
      component.remove();
      this.go(isElement(parent) ? parent : undefined);
      this.status.textContent = translate('deletedElement', this.titleOf(contentOf(component).type));
    };

    return h(
      'div',
      { class: 'sfpb-actions' },
      mover(-1, translate('moveUp')),
      mover(1, translate('moveDown')),
      h('button', { type: 'button', click: remove }, translate('delete')),
    );
  }

  private contentList(parent: Component): HTMLElement[] {
    const children = childrenOf(parent);

    return children.length === 0
      ? []
      : [
          h('h3', {}, this.host.translate(isElement(parent) ? 'content' : 'pageContent')),
          h(
            'ol',
            { class: 'sfpb-content' },
            ...children.map((child) =>
              h('li', {}, h('button', { type: 'button', click: () => this.go(child) }, this.labelOf(child))),
            ),
          ),
        ];
  }

  /** The title of an element, with the beginning of its text to tell it from others. */
  private labelOf(component: Component): string {
    const { type, props } = contentOf(component);
    const setting = this.elements.get(type)?.settings.find((item) => item.type === 'text' || item.type === 'richText');
    const text = setting === undefined || setting.responsive ? '' : String(props[setting.name] ?? '');
    const plain = setting?.type === 'richText' ? (parse(text).textContent ?? '') : text;
    const short = [...plain.trim()].slice(0, 40).join('');

    return short === '' ? this.titleOf(type) : `${this.titleOf(type)}: ${short}`;
  }

  /** Selects an element from the panel, and keeps the keyboard focus there. */
  private go(component: Component | undefined): void {
    this.select(component);
    this.panelHeading()?.focus();
  }
}

interface Place {
  parent: Component;
  at: number;
}

/** The id of the element that a path such as /root/0/children/2/props/text points into. */
function idAt(page: Page, path: string): string | null {
  let nodes: PageNode[] = page.root;
  let id: string | null = null;

  for (const [, index] of path.matchAll(/\/(?:root|children)\/(\d+)/g)) {
    const node = nodes[Number(index)];

    if (node === undefined) {
      break;
    }

    id = node.id;
    nodes = node.children;
  }

  return id;
}
