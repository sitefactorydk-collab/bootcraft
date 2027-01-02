/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Component, Editor } from 'grapesjs';
import type { Content } from './adapter';
import { childrenOf, COMPONENT_TYPE, contentOf, isElement, toComponent, toNode, toPage } from './adapter';
import type { Device } from './canvas';
import {
  applyBreakpoints,
  DEVICES,
  fit,
  isOnPage,
  move,
  rootUnderPointer,
  setCss,
  SETTLE_TIME,
  show,
  startCanvas,
} from './canvas';
import { isAllowed, LABEL, redraw, reveal, spotsOf } from './canvas-element';
import { copy, copyOf, paste, whyNotCopy } from './clipboard';
import type { TextControl, Tools } from './controls';
import { firstControl, settingsForm } from './controls';
import { changeDesign } from './design-dialog';
import { chooseStored } from './choose-stored';
import { ask } from './dialog';
import { h, uniqueId } from './dom';
import { elementList } from './element-list';
import { History } from './history';
import type { CanvasStyles, Conflict, Host, Problem, StoredPage } from './host';
import { LayerTree } from './layer-tree';
import type { Page, PageNode } from './page';
import { createForUser, createNode, isSamePage } from './page';
import { parse, RichText } from './rich-text';
import type { Design, Schema, Setting, StyleValue } from './schema';
import { Elements } from './schema';
import type { Action } from './shortcuts';
import { actionFor, ariaKeys, keysFor, LISTED } from './shortcuts';
import { stylePanel } from './style-panel';
import { breakpointFor, pageCss, valueAt, withStyle } from './styles';
import { tabs } from './tabs';
import type { Spot } from './template';
import { closeSpot, openSpot, setCursorAtEnd, writePlainText } from './writing';

export interface PageEditor {
  /** The page as it would be saved now. */
  getPage(): Page;
  save(): Promise<void>;
}

/** How long a message about what has just happened stays. */
const MESSAGE_TIME = 6000;

/**
 * The full-screen editor: elements and layers on the left, the page in the middle, settings on the right.
 *
 * The option "unavailable" holds the ids of elements that the server cannot use as they were saved, "mayUseHtml" says
 * whether the user has the permission for raw HTML, "design" holds the global colours and fonts, also as CSS variables,
 * "revision" is what the CMS wants back when it saves the page, and "isUnsaved" says that the page is not stored yet,
 * for example because it was made from a text.
 */
export async function createEditor(
  container: HTMLElement,
  options: {
    page: Page;
    schema: Schema;
    host: Host;
    unavailable?: string[];
    mayUseHtml?: boolean;
    design?: { design: Design; css: string };
    revision?: string;
    isUnsaved?: boolean;
  },
): Promise<PageEditor> {
  const elements = new Elements(
    options.schema,
    new Set(options.unavailable),
    options.mayUseHtml,
    options.host.fields,
    options.host.navigation,
    options.host.tools,
  );
  const shell = new Shell(
    container,
    elements,
    options.host,
    options.page,
    options.design,
    options.revision,
    options.isUnsaved,
  );
  await shell.start();

  return shell;
}

class Shell implements PageEditor {
  private editor!: Editor;
  private styles!: CanvasStyles;
  private isSaving = false;
  private readonly richText: RichText;

  private readonly canvas = h('div', { class: 'bootcraft-canvas' });
  private readonly emptyHint: HTMLElement;
  private readonly history: History;
  private readonly tree: LayerTree;
  private readonly status = h('p', { class: 'bootcraft-status', role: 'status' });
  private readonly message = h('p', { class: 'bootcraft-message', role: 'status' });
  private readonly alert = h('div', { class: 'bootcraft-alert', role: 'alert' });
  private readonly saveButton: HTMLButtonElement;
  private readonly undoButton: HTMLButtonElement;
  private readonly redoButton: HTMLButtonElement;
  private readonly side: HTMLElement;
  private readonly panel: HTMLElement;
  private readonly deviceSelect: HTMLSelectElement;

  constructor(
    private readonly container: HTMLElement,
    private readonly elements: Elements,
    private readonly host: Host,
    /** The page as the server has it. */
    private saved: Page,
    private design: { design: Design; css: string } = { design: { colors: [], fonts: [] }, css: '' },
    /** Belongs to what the user has seen last of what the server has. */
    private revision = '',
    private readonly isUnsaved = false,
  ) {
    this.richText = new RichText(elements.schema);
    this.emptyHint = h(
      'div',
      { class: 'bootcraft-empty', hidden: true },
      h('p', {}, host.translate('emptyPage')),
      this.libraryButton('startWithTemplate', true),
    );
    this.history = new History(saved);
    this.saveButton = this.button('save', { class: 'bootcraft-primary' });
    this.undoButton = this.button('undo');
    this.redoButton = this.button('redo');
    this.panel = h('div', { class: 'bootcraft-panel' });
    this.deviceSelect = this.devices();
    this.tree = new LayerTree(host.translate('layers'), {
      root: () => this.wrapper,
      selected: () => this.selected,
      label: (component) => this.labelOf(component),
      select: (component) => this.select(component),
      open: (component) => {
        this.select(component);
        this.focusSettings();
      },
      canMove: (component, parent) => isAllowed(component, parent, elements),
      move: (component, parent, at) => {
        const isLater = component.parent() === parent && component.index() < at;
        this.act(() => move(component, parent, isLater ? at - 1 : at));
        this.select(component);
      },
    });
    this.side = h(
      'section',
      { class: 'bootcraft-side', 'aria-label': host.translate('elements') },
      ...tabs(host.translate('elements'), [
        {
          title: host.translate('elements'),
          content: [
            this.libraryButton('openLibrary'),
            ...elementList(elements, host.translate, {
              add: (type) => this.add(type),
              startDrag: (type, event) => this.startDrag(type, event),
              // Nothing was dropped if there is no effect, for example after Escape.
              endDrag: (event) => this.editor.Blocks.endDrag(event.dataTransfer?.dropEffect === 'none'),
            }),
          ].filter((item) => item !== null),
        },
        {
          title: host.translate('layers'),
          content: [h('p', { class: 'bootcraft-help' }, host.translate('layersHelp')), this.tree.element],
          onShow: () => this.selected && this.tree.render(),
        },
      ]),
    );
  }

  async start(): Promise<void> {
    const { translate } = this.host;

    this.container.classList.add('bootcraft');
    // Nothing can be added before the canvas is there.
    this.container.inert = true;
    this.container.replaceChildren(
      this.bar(),
      this.alert,
      h(
        'div',
        { class: 'bootcraft-main' },
        this.side,
        h(
          'main',
          { class: 'bootcraft-stage', 'aria-label': translate('canvas') },
          this.canvas,
          this.emptyHint,
          this.message,
        ),
        h('section', { class: 'bootcraft-side', 'aria-label': translate('settings') }, this.panel),
      ),
    );

    this.styles = await this.host.canvasStyles();
    this.editor = await startCanvas(
      this.canvas,
      this.saved,
      this.elements,
      this.styles,
      translate,
      this.host.media?.url,
    );

    setCss(this.editor, 'design', this.design.css);
    this.addCommands();
    this.editor.on('component:selected component:deselected', () => this.selectionChanged());
    this.editor.on('component:add component:remove', () => this.changed());
    this.editor.on('component:drag:end', () => this.dropped());
    this.editor.on('block:drag:stop', (component: Component | undefined) => {
      // GrapesJS gives null or undefined if nothing was dropped.
      if (component == null) {
        // GrapesJS has cleared the selection.
        this.select(this.selectedBefore);
        this.tell(translate('notDropped', this.draggedTitle));
      } else {
        this.dropped(component);
      }
    });
    this.listen();
    new ResizeObserver(() => fit(this.editor, this.canvas)).observe(this.canvas);
    addEventListener('beforeunload', (event) => {
      if (this.isChanged()) {
        event.preventDefault();
      }
    });

    fit(this.editor, this.canvas);
    // What the canvas makes of the page is where the history starts.
    this.history.replace(this.getPage());

    if (this.isUnsaved) {
      this.saved = { ...this.saved, root: [] };
    }

    this.showStyles();
    this.renderPanel();
    this.tree.render();
    this.showState();
    await new Promise((resolve) => setTimeout(resolve, SETTLE_TIME));
    this.container.inert = false;

    if (this.styles.isAlone === true) {
      this.tell(translate('noPlace'));
    }
  }

  getPage(): Page {
    return toPage(this.wrapper, this.elements.schema.schemaVersion);
  }

  async save(): Promise<void> {
    await this.store();
  }

  /** @returns Whether everything is saved now. */
  private async store(): Promise<boolean> {
    if (this.isSaving) {
      return false;
    }

    const { translate } = this.host;
    this.commit();
    const sent = this.getPage();

    this.isSaving = true;
    this.saveButton.setAttribute('aria-disabled', 'true');
    this.alert.replaceChildren();
    this.showStatus(translate('saving'));

    const result = await this.host.save(sent, this.revision);

    this.isSaving = false;
    this.saveButton.removeAttribute('aria-disabled');

    if (!result.ok) {
      this.showStatus(translate('notSaved'));

      if (result.conflict !== undefined) {
        return this.solve(result.conflict);
      }

      this.showProblems(result.message, result.problems, sent);

      return false;
    }

    this.saved = result.page;
    this.revision = result.revision;

    // The site may have removed formatting. Show that, unless the user has gone on working in the meantime.
    if (!isSamePage(result.page, sent) && isSamePage(this.getPage(), sent)) {
      this.stopWriting();
      show(this.editor, result.page, this.elements);
      this.showStyles();
      this.history.replace(this.getPage());
      this.renderPanel();
      this.tree.render();
      this.alert.replaceChildren(h('p', {}, translate('saveChanged')));
    }

    const isSaved = !this.isChanged();
    this.showStatus(translate(isSaved ? 'saved' : 'unsaved'));

    return isSaved;
  }

  /**
   * Somebody else has saved the page in the meantime, or is working on it. The user decides what happens.
   *
   * @returns Whether everything is saved now.
   */
  private async solve(conflict: Conflict): Promise<boolean> {
    const { translate } = this.host;
    const { by, date, isOpen, revision, stored } = conflict;
    const isChanged = revision !== this.revision;
    const answer = await ask<'stay' | 'theirs' | 'replace'>(
      this.container,
      translate(isOpen ? 'conflictOpenTitle' : 'conflictTitle'),
      [
        h(
          'p',
          {},
          translate(isOpen ? 'conflictOpen' : 'conflictSaved', by || translate('somebody'), this.formatDate(date)),
        ),
        isOpen ? '' : h('p', {}, translate('conflictHelp')),
      ],
      [
        { text: translate('keepEditing'), value: 'stay', isPrimary: true },
        ...(stored === null || !isChanged ? [] : [{ text: translate('showOther'), value: 'theirs' as const }]),
        ...(isOpen ? [] : [{ text: translate('replaceOther'), value: 'replace' as const }]),
      ],
    );

    if (answer === 'replace') {
      this.revision = revision;

      return this.store();
    }

    if (answer === 'theirs' && stored !== null) {
      this.showStored(stored);
      this.saved = stored.page;
      this.revision = revision;
      this.showState();
    }

    return false;
  }

  /** Puts another page into the editor. It is one step in the history. */
  private showStored({ page, unavailable }: StoredPage): void {
    this.stopWriting();
    this.commit();
    unavailable.forEach((id) => this.elements.unavailable.add(id));
    this.select(undefined);
    show(this.editor, page, this.elements);
    this.changeKey = null;
    this.commit();
    this.renderPanel();
    this.editor.refresh();
  }

  /** With seconds, two versions of the same minute can be told apart. */
  private formatDate(date: string, timeStyle: 'short' | 'medium' = 'short'): string {
    const { lang } = document.documentElement;

    return new Intl.DateTimeFormat(lang || undefined, { dateStyle: 'medium', timeStyle }).format(new Date(date));
  }

  private async showVersions(): Promise<void> {
    const { translate, versions } = this.host;

    if (versions === undefined) {
      return;
    }

    this.stopWriting();
    const chosen = await chooseStored(this.container, translate, this.styles, {
      title: translate('versions'),
      action: translate('restore'),
      list: async () => {
        const { isOn, versions: all } = await versions.list();

        return {
          help: translate(isOn ? (all.length === 0 ? 'noVersions' : 'versionsHelp') : 'versionsOff'),
          entries: all.map(({ id, date, by, isCurrent }) => ({
            title: isCurrent
              ? translate('currentVersion', this.formatDate(date, 'medium'))
              : this.formatDate(date, 'medium'),
            details: by || translate('somebody'),
            read: () => versions.read(id),
          })),
        };
      },
    });

    if (chosen !== null) {
      this.showStored(chosen.stored);
      this.tell(translate('restored', chosen.entry.title));
    }
  }

  /** A button that opens the library, or null if there is none. */
  private libraryButton(text: 'openLibrary' | 'startWithTemplate', templatesFirst = false): HTMLElement | null {
    return this.host.library === undefined
      ? null
      : h(
          'button',
          { type: 'button', class: 'bootcraft-library', click: () => void this.showLibrary(templatesFirst) },
          this.host.translate(text),
        );
  }

  private async showLibrary(templatesFirst: boolean): Promise<void> {
    const { translate, library } = this.host;

    if (library === undefined) {
      return;
    }

    this.stopWriting();
    const chosen = await chooseStored(this.container, translate, this.styles, {
      title: translate('openLibrary'),
      action: translate('addToPage'),
      list: async () => {
        const { sections, templates } = await library.list();
        const saved = sections.map(({ id, title, date, by, mayDelete }) => ({
          group: translate('savedSections'),
          title,
          details: `${by || translate('somebody')}, ${this.formatDate(date)}`,
          read: () => library.readSection(id),
          ...(mayDelete ? { remove: () => library.removeSection(id) } : {}),
        }));
        const ours = templates.map(({ id, title, description }) => ({
          group: translate('pageTemplates'),
          title,
          details: description,
          read: () => library.readTemplate(id),
        }));

        return {
          help: `${translate('libraryHelp')}${sections.length === 0 ? ` ${translate('noSections')}` : ''}`,
          entries: templatesFirst ? [...ours, ...saved] : [...saved, ...ours],
        };
      },
      check: ({ page, unavailable }) =>
        unavailable.length > 0 || page.root.some((node) => whyNotCopy(node, this.elements) !== null)
          ? translate('cannotAddStored')
          : null,
    });

    if (chosen !== null) {
      this.addStored(chosen.stored.page);
      this.tell(translate('addedStored', chosen.entry.title));
    }
  }

  /** Adds copies of all sections after the one in which something is selected, or at the end. */
  private addStored(page: Page): void {
    const { selected, wrapper } = this;
    const sections = childrenOf(wrapper);
    const near = sections.find((section) => section === selected || selected?.parents().includes(section) === true);
    const at = near === undefined ? sections.length : near.index() + 1;
    let added: Component[] = [];

    this.act(() => (added = page.root.map((node, i) => this.insert(copyOf(node), { parent: wrapper, at: at + i }))));
    this.select(added[0]);
  }

  /** Asks for a name, and puts the selected section into the library. */
  private async saveSection(component: Component): Promise<void> {
    const { translate, library } = this.host;
    this.stopWriting();
    const node = toNode(component);
    const reason = whyNotCopy(node, this.elements);

    if (reason !== null) {
      this.tell(translate(reason));

      return;
    }

    const first = component.findType(COMPONENT_TYPE).find((inner) => contentOf(inner).type === 'heading');
    const id = uniqueId();
    const name = h('input', { type: 'text', id, maxlength: 100, autofocus: true });
    name.value = String((first && contentOf(first).props.text) ?? '').slice(0, 100);
    const alert = h('div', { role: 'alert', class: 'bootcraft-error' });

    const store = async (): Promise<boolean> => {
      alert.replaceChildren();

      try {
        await library?.addSection?.(name.value, { schemaVersion: this.elements.schema.schemaVersion, root: [node] });

        return true;
      } catch (error) {
        alert.textContent = (error as Error).message;

        return false;
      }
    };

    const isSaved = await ask(
      this.container,
      translate('saveSection'),
      [
        h('p', { class: 'bootcraft-help' }, translate('saveSectionHelp')),
        h(
          'div',
          { class: 'bootcraft-field' },
          h('label', { class: 'bootcraft-label', for: id }, translate('nameOfSection')),
          name,
        ),
        alert,
      ],
      [
        { text: translate('save'), value: true, isPrimary: true, before: store },
        { text: translate('cancel'), value: false },
      ],
    );

    if (isSaved === true) {
      this.tell(translate('sectionSaved', name.value.trim()));
    }
  }

  private get wrapper(): Component {
    return this.editor.getWrapper() as Component;
  }

  private get selected(): Component | undefined {
    const component = this.editor.getSelected();

    return isElement(component) ? component : undefined;
  }

  private isChanged(): boolean {
    return !isSamePage(this.getPage(), this.saved);
  }

  private pendingChange = 0;
  private changeKey: string | null = null;

  /**
   * Something is different now. Several events belong to one change, and comparing a large page takes a moment, so the
   * rest follows a little later.
   *
   * @param key See History.record().
   */
  private changed(key: string | null = null): void {
    this.changeKey = key;
    clearTimeout(this.pendingChange);
    this.pendingChange = window.setTimeout(() => this.commit(), 100);
  }

  /** Puts everything that has changed until now into the history. */
  private commit(): void {
    clearTimeout(this.pendingChange);
    this.pendingChange = 0;
    this.wrapLoose();

    if (this.history.record(this.getPage(), this.changeKey)) {
      this.showStyles();
      this.tree.render();
      this.showState();
    }

    this.changeKey = null;
  }

  /** Does something that is one step in the history. */
  private act(change: () => void): void {
    this.stopWriting();
    this.commit();
    change();
    this.changeKey = null;
    this.commit();
    this.editor.refresh();
  }

  private showState(): void {
    const { translate } = this.host;

    this.emptyHint.hidden = childrenOf(this.wrapper).length > 0;
    this.undoButton.setAttribute('aria-disabled', String(!this.history.canUndo));
    this.redoButton.setAttribute('aria-disabled', String(!this.history.canRedo));

    if (!this.isSaving) {
      const isChanged = this.isChanged();

      if (isChanged || this.status.textContent === translate('unsaved')) {
        this.showStatus(isChanged ? translate('unsaved') : '');
      }
    }
  }

  /** Whether the page is saved. */
  private showStatus(text: string): void {
    // Screen readers would read it again.
    if (this.status.textContent !== text) {
      this.status.textContent = text;
    }
  }

  private messageTimer = 0;

  /** Tells what has just happened. */
  private tell(text: string): void {
    clearTimeout(this.messageTimer);
    this.message.textContent = text;
    this.messageTimer = window.setTimeout(() => (this.message.textContent = ''), MESSAGE_TIME);
  }

  /**
   * Puts a section around everything that stands on the page without one, because it was dropped there.
   *
   * @param near The section that the mouse was over. Near its edge, GrapesJS takes the page itself instead.
   */
  private wrapLoose(near?: Component): void {
    for (const component of childrenOf(this.wrapper)) {
      const { type, unavailable } = contentOf(component);

      if (unavailable !== null || this.elements.allows(null, type)) {
        continue;
      }

      const at = component.index();

      if (near !== undefined && near !== component && this.canContain(near, type)) {
        move(component, near, near.index() < at ? childrenOf(near).length : 0);

        continue;
      }

      const isSelected = this.selected === component;
      const node = this.wrapped(toNode(component));
      component.remove();
      const inner = this.innermost(this.insert(node, { parent: this.wrapper, at }), type);

      if (isSelected) {
        this.select(inner);
      }
    }
  }

  private dropped(component?: Component): void {
    if (component !== undefined && this.selected !== component) {
      this.editor.select(component);
    }

    this.wrapLoose(rootUnderPointer(this.editor));
    // The panel shows where the element is, and that has changed.
    this.commit();
    this.renderPanel();
  }

  private selectionChanged(): void {
    if (this.writing !== null && this.selected !== this.writing.component) {
      this.stopWriting();
    }

    reveal(this.selected, this.wrapper);
    this.editor.refresh();
    this.renderPanel();
    this.tree.render();
  }

  /** The buttons on the selected element in the preview. */
  private addCommands(): void {
    for (const action of ['selectParent', 'duplicate', 'delete'] as const) {
      this.editor.Commands.add(`bootcraft:${action}`, { run: () => this.run(action) });
    }
  }

  private listen(): void {
    const frame = this.editor.Canvas.getDocument() as Document;
    const onKey = (event: KeyboardEvent) => {
      // A dialog has its own keys, and an editor that was taken off the page has none.
      if (event.defaultPrevented || !this.container.isConnected || this.container.querySelector('dialog') !== null) {
        return;
      }

      const action = actionFor(event);

      if (action !== null) {
        event.preventDefault();
        this.run(action);
      } else if (this.writing !== null && event.key === 'Escape' && event.view === frame.defaultView) {
        event.preventDefault();
        this.stopWriting();
      }
    };

    document.addEventListener('keydown', (event) => {
      // GrapesJS repeats every key from the preview here.
      if (!this.canvas.contains(event.target as Node)) {
        onKey(event);
      }
    });
    frame.addEventListener('keydown', onKey);
    frame.addEventListener('dblclick', (event) => this.writeAt(event.target as Element));
    // A tab belongs to its panel, not to the element that shows it.
    frame.addEventListener(
      'click',
      (event) => {
        const label = (event.target as Element).closest(`[${LABEL}]`);

        if (label !== null) {
          event.preventDefault();
          event.stopPropagation();
          this.select(this.find(label.getAttribute(LABEL)));
        }
      },
      true,
    );
    // Before GrapesJS selects something else.
    frame.addEventListener(
      'mousedown',
      (event) => {
        if (this.writing?.area.contains(event.target as Node) === false) {
          this.stopWriting();
        }
      },
      true,
    );
    // The text buttons in the panel work on the text in the preview.
    this.container.addEventListener('focusin', (event) => {
      const target = event.target as Element;

      if (!this.canvas.contains(target) && target.closest('.bootcraft-text-tools, .bootcraft-link') === null) {
        this.stopWriting();
      }
    });
  }

  private run(action: Action): void {
    // A button of the panel is a new one afterwards, and must keep the focus.
    const focused = (document.activeElement as HTMLElement | null)?.closest<HTMLElement>(
      '.bootcraft-panel [data-action]',
    );
    const actions: Record<Action, () => void> = {
      save: () => void this.save(),
      undo: () => this.goTo('undo'),
      redo: () => this.goTo('redo'),
      copy: () => this.copy(),
      cut: () => this.copy() && this.remove(),
      paste: () => this.paste(),
      duplicate: () => this.duplicate(),
      delete: () => this.remove(),
      moveUp: () => this.moveBy(-1),
      moveDown: () => this.moveBy(1),
      selectParent: () => this.selectParent(),
      write: () => this.write(),
      nextArea: () => this.nextArea(),
      shortcuts: () => void this.showShortcuts(),
    };

    actions[action]();

    if (focused != null && !focused.isConnected) {
      const again = this.panel.querySelector<HTMLElement>(`[data-action="${focused.dataset.action}"]`);
      (action === 'delete' ? this.panelHeading() : (again ?? this.panelHeading()))?.focus();
    }
  }

  private goTo(direction: 'undo' | 'redo'): void {
    const { translate } = this.host;
    const writing = this.writing;
    const focused = document.activeElement as HTMLElement | null;
    const setting = focused?.closest<HTMLElement>('.bootcraft-panel [data-setting]')?.dataset.setting;
    const wasInPanel = this.panel.contains(focused);

    this.stopWriting();
    this.commit();
    const page = this.history[direction]();

    if (page === null) {
      this.tell(translate(direction === 'undo' ? 'nothingToUndo' : 'nothingToRedo'));

      return;
    }

    // If the selected element is gone, the one around it is the closest.
    const before = [this.selected, ...(this.selected?.parents() ?? [])].filter(isElement);
    const changed = show(this.editor, page, this.elements);
    this.showStyles();
    clearTimeout(this.pendingChange);

    // Show what is different now.
    const selected = changed ?? before.find((component) => isOnPage(this.editor, component));

    if (this.selected === selected) {
      this.renderPanel();
    } else {
      this.select(selected);
    }

    this.tree.render();
    this.showState();
    this.editor.refresh();
    this.tell(translate(direction === 'undo' ? 'undone' : 'redone'));

    if (writing !== null && selected === writing.component) {
      this.write();
    } else if (wasInPanel) {
      const row = this.panel.querySelector<HTMLElement>(`[data-setting="${setting}"]`);
      ((row && firstControl(row)) ?? this.panelHeading())?.focus();
    }
  }

  private copy(): boolean {
    const component = this.selected;

    if (component === undefined) {
      return false;
    }

    this.stopWriting();
    const node = toNode(component);
    const reason = whyNotCopy(node, this.elements);

    if (reason !== null) {
      this.tell(this.host.translate(reason));

      return false;
    }

    copy(node);
    this.tell(this.host.translate('copied', this.titleOf(node.type)));

    return true;
  }

  private paste(): void {
    const node = paste(this.elements);

    if (node === null) {
      this.tell(this.host.translate('cannotPaste'));

      return;
    }

    this.put(node);
  }

  private duplicate(): void {
    const component = this.selected;

    if (component === undefined) {
      return;
    }

    this.stopWriting();
    const node = toNode(component);
    const reason = whyNotCopy(node, this.elements);

    if (reason !== null) {
      this.tell(this.host.translate(reason));

      return;
    }

    const place = { parent: component.parent() as Component, at: component.index() + 1 };
    let added: Component | undefined;
    this.act(() => (added = this.insert(copyOf(node), place)));
    this.select(added);
    this.tell(this.host.translate('addedElement', this.titleOf(node.type)));
  }

  private remove(): void {
    const component = this.selected;

    if (component === undefined) {
      return;
    }

    const parent = component.parent();
    this.act(() => component.remove());
    this.select(isElement(parent) ? parent : undefined);
    this.tell(this.host.translate('deletedElement', this.titleOf(contentOf(component).type)));
  }

  private moveBy(by: number): void {
    const component = this.selected;
    const parent = component?.parent();
    const at = (component?.index() ?? 0) + by;

    if (component !== undefined && parent !== undefined && at >= 0 && at < childrenOf(parent).length) {
      this.act(() => move(component, parent, at));
      this.select(component);
      this.renderPanel();
    }
  }

  private selectParent(): void {
    const parent = this.selected?.parent();

    if (parent !== undefined) {
      this.select(isElement(parent) ? parent : undefined);
    }
  }

  /** The keyboard goes from the elements or layers to the settings, and then to the bar at the top. */
  private nextArea(): void {
    const areas = [this.side, this.panel, this.container.querySelector('.bootcraft-bar') as HTMLElement];
    const at = areas.findIndex((area) => area.contains(document.activeElement));
    const next = areas[(at + 1) % areas.length] as HTMLElement;
    const target =
      next === this.panel
        ? this.panelHeading()
        : next === this.side
          ? next.querySelector<HTMLElement>('[role="tab"][aria-selected="true"]')
          : next.querySelector<HTMLElement>('button');
    target?.focus();
  }

  private async showShortcuts(): Promise<void> {
    const { translate } = this.host;
    const names = (action: Action) => translate(action);
    const list = LISTED.map((action) =>
      h('div', {}, h('dt', {}, names(action)), h('dd', {}, h('kbd', {}, keysFor(action, translate)))),
    );

    await ask(
      this.container,
      translate('shortcuts'),
      [h('p', { class: 'bootcraft-help' }, translate('shortcutsHelp')), h('dl', { class: 'bootcraft-keys' }, ...list)],
      [{ text: translate('close'), value: true, isPrimary: true }],
    );
  }

  /** The element in whose text somebody writes in the preview. */
  private writing: { component: Component; setting: string; area: HTMLElement } | null = null;

  /** The controls of the texts of the selected element. */
  private texts = new Map<string, TextControl>();

  /** A double-click. */
  private writeAt(target: Element): void {
    const component = this.selected;

    // It is a double-click on a word that is already being written.
    if (component === undefined || this.writing !== null || !component.getEl()?.contains(target)) {
      return;
    }

    const spots = spotsOf(component);
    const spot = spots.find(({ parent }) => parent.contains(target)) ?? (spots.length === 1 ? spots[0] : undefined);

    // There is nothing to write in yet, or it is in a list.
    if (spot === undefined || !this.startWriting(component, spot)) {
      this.focusSettings();
    }
  }

  /** With the keyboard, the cursor starts at the end. */
  private write(): void {
    const component = this.selected;
    const spot = component && spotsOf(component)[0];

    if (component === undefined) {
      return;
    }

    if (spot !== undefined && this.startWriting(component, spot)) {
      setCursorAtEnd((this.writing as unknown as { area: HTMLElement }).area);
    } else {
      this.focusSettings();
    }
  }

  private startWriting(component: Component, spot: Spot): boolean {
    const setting = this.elements
      .get(contentOf(component).type)
      ?.settings.find(({ name }) => name === spot.setting) as Setting;
    const control = this.texts.get(spot.setting);
    const area = control === undefined ? null : openSpot(spot);

    if (control === undefined || area === null) {
      return false;
    }

    this.writing = { component, setting: setting.name, area };

    if (spot.kind === 'richText') {
      control.writeIn?.(area);
    } else {
      const change = (text: string) => {
        this.setSetting(component, setting.name, text);
        control.show(text);
      };
      writePlainText(area, setting.maxLength ?? Infinity, change, () => this.stopWriting());
    }

    this.editor.Canvas.getWindow().focus();
    area.focus();

    return true;
  }

  private stopWriting(): void {
    if (this.writing === null) {
      return;
    }

    const { component, setting } = this.writing;
    const control = this.texts.get(setting);
    this.writing = null;
    this.commit();
    closeSpot();

    if (isOnPage(this.editor, component)) {
      redraw(component);
      // GrapesJS still has the old element, for its buttons and for the label under the mouse.
      this.editor.getModel().setHovered(undefined);
      this.editor.trigger('component:update', component);
      control?.show(String(contentOf(component).props[setting]));
    }

    control?.writeIn?.(null);
    this.editor.refresh();
  }

  private setSetting(component: Component, name: string, value: unknown): void {
    const { id } = contentOf(component);
    const key = `${id}/${name}`;

    if (this.pendingChange !== 0 && this.changeKey !== key) {
      this.commit();
    }

    const content = contentOf(component);
    const node: Content = { ...content, props: { ...content.props, [name]: value } };
    const writing = this.writing?.component === component && this.writing.setting === name;
    component.set({ node } as never, { writing } as never);
    this.editor.refresh({ tools: true });
    this.changed(key);
  }

  /** Gives the preview the CSS for the styles of all elements, as visitors get it. */
  private showStyles(): void {
    setCss(this.editor, 'page', pageCss(this.getPage(), this.elements, this.host.media?.url));
  }

  /** The screen size whose styles are changed in the panel. */
  private styleSize = 'base';

  private setStyle(component: Component, name: string, value: StyleValue | undefined): void {
    const { styles: before, ...content } = contentOf(component);
    const key = `${content.id}/styles/${name}/${this.styleSize}`;

    if (this.pendingChange !== 0 && this.changeKey !== key) {
      this.commit();
    }

    const styles = withStyle(before, name, this.styleSize, value, this.elements.schema);
    const node: Content = styles === undefined ? content : { ...content, styles };
    component.set({ node } as never);
    this.showStyles();
    this.editor.refresh();
    this.changed(key);
  }

  /** Shows the preview in the size that is being changed. For all screens, any size will do. */
  private setStyleSize(size: string): void {
    this.styleSize = size;

    if (size !== 'base') {
      const { schema } = this.elements;
      const device = (Object.keys(DEVICES) as Device[]).find((name) => breakpointFor(DEVICES[name], schema) === size);
      this.setDevice(device ?? 'desktop');
    }

    this.renderPanel();
    this.panel.querySelector<HTMLElement>('[data-setting="style-size"] select')?.focus();
  }

  private async changeDesign(): Promise<void> {
    const { translate, saveDesign } = this.host;

    if (saveDesign === undefined) {
      return;
    }

    this.stopWriting();
    const saved = await changeDesign(
      this.container,
      this.design.design,
      (design) => saveDesign.call(this.host, design),
      this.tools(),
    );

    if (saved !== null) {
      this.design = saved;
      setCss(this.editor, 'design', saved.css);
      this.renderPanel();
      this.editor.refresh();
      this.tell(translate('designSaved'));
    }
  }

  /** A button for something that also has a shortcut. */
  private button(action: Action, attributes: Record<string, string> = {}, text = this.host.translate(action)) {
    return h(
      'button',
      {
        type: 'button',
        title: `${this.host.translate(action)} (${keysFor(action, this.host.translate)})`,
        'aria-keyshortcuts': ariaKeys(action),
        'data-action': action,
        click: (event: MouseEvent) => {
          // Safari does not do that by itself.
          (event.currentTarget as HTMLElement).focus();
          this.run(action);
        },
        ...attributes,
      },
      text,
    );
  }

  private bar(): HTMLElement {
    const { host } = this;
    const { translate } = host;
    const leave = (go: () => void) => async () => {
      this.stopWriting();

      if (await this.mayLeave()) {
        // The browser would ask again.
        this.saved = this.getPage();
        go();
      }
    };
    const button = (text: string, click: () => void) => h('button', { type: 'button', click }, text);

    return h(
      'header',
      { class: 'bootcraft-bar' },
      h('h1', {}, translate('editor')),
      h('div', { class: 'bootcraft-history' }, this.undoButton, this.redoButton),
      h('label', { class: 'bootcraft-devices' }, translate('device'), this.deviceSelect),
      this.status,
      host.versions === undefined ? null : button(translate('versions'), () => void this.showVersions()),
      host.saveDesign === undefined ? null : button(translate('colorsAndFonts'), () => void this.changeDesign()),
      this.button('shortcuts'),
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

  /** Asks what to do with changes that are not saved. */
  private async mayLeave(): Promise<boolean> {
    const { translate } = this.host;

    if (!this.isChanged()) {
      return true;
    }

    const answer = await ask<'save' | 'discard' | 'stay'>(
      this.container,
      translate('unsavedTitle'),
      [h('p', {}, translate('unsavedQuestion'))],
      [
        { text: translate('save'), value: 'save', isPrimary: true },
        { text: translate('discard'), value: 'discard' },
        { text: translate('keepEditing'), value: 'stay' },
      ],
    );

    // If the page cannot be saved, the editor stays open and says why.
    return answer === 'discard' || (answer === 'save' && (await this.store()));
  }

  private devices(): HTMLSelectElement {
    const { translate } = this.host;
    const select = h(
      'select',
      {
        change: () => {
          this.setDevice(select.value as Device);

          // What is changed for larger screens could not be seen in this preview.
          if (DEVICES[select.value as Device] < (this.elements.schema.widths[this.styleSize] ?? 0)) {
            this.styleSize = 'base';
            this.renderPanel();
          }
        },
      },
      ...(Object.keys(DEVICES) as Device[]).map((device) =>
        h('option', { value: device }, translate('screenSize', translate(device), String(DEVICES[device]))),
      ),
    );
    select.value = 'desktop';

    return select;
  }

  private setDevice(device: Device): void {
    this.deviceSelect.value = device;
    this.editor.setDevice(device);
    fit(this.editor, this.canvas);
    applyBreakpoints(this.editor);
    // They say what is hidden at this size.
    this.tree.render();
  }

  private draggedTitle = '';
  private selectedBefore: Component | undefined;

  private startDrag(type: string, event: DragEvent): void {
    this.stopWriting();
    this.draggedTitle = this.titleOf(type);
    this.selectedBefore = this.selected;
    // Firefox needs some data. GrapesJS uses the block instead.
    event.dataTransfer?.setData('text', type);

    const content = toComponent(createForUser(type, this.elements), this.elements);
    // GrapesJS would keep the content of the last drag, with its id.
    this.editor.Blocks.remove('bootcraft-drag');
    const block = this.editor.Blocks.add('bootcraft-drag', { label: '', content: content as never, select: true });
    this.editor.Blocks.startDrag(block, event);
  }

  private add(type: string): void {
    this.put(createForUser(type, this.elements));
    this.focusSettings();
  }

  /**
   * Puts an element next to or inside the selected one. What it needs around it is added too.
   */
  private put(node: PageNode): void {
    const { type } = node;
    let added: Component | undefined;

    this.act(() => {
      let place = this.placeFor(type);
      let whole = node;

      // Without a row, a column can only come with one, and a tab only with tabs.
      while (
        place === null &&
        !this.elements.allows('section', whole.type) &&
        !this.elements.allows(null, whole.type)
      ) {
        whole = createNode(this.elements.parentFor(whole.type), this.elements, {}, [whole]);
        place = this.placeFor(whole.type);
      }

      added = this.insert(
        place === null ? this.wrapped(whole) : whole,
        place ?? { parent: this.wrapper, at: childrenOf(this.wrapper).length },
      );
    });

    // The user asked for this element, not for the section or row that came along.
    this.select(this.innermost(added as unknown as Component, type));
    this.tell(this.host.translate('addedElement', this.titleOf(type)));
  }

  /** The element with what it needs around it to stand on the page itself. */
  private wrapped(node: PageNode): PageNode {
    return this.elements.allows(null, node.type)
      ? node
      : this.wrapped(createNode(this.elements.parentFor(node.type), this.elements, {}, [node]));
  }

  /** Looks for an element that was added together with others around it. */
  private innermost(component: Component, type: string): Component {
    let found = component;

    while (contentOf(found).type !== type) {
      found = childrenOf(found)[0] as Component;
    }

    return found;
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
    this.select(this.find(id));
    this.panelHeading()?.focus();
  }

  /** The element with this id. */
  private find(id: string | null, parent = this.wrapper): Component | undefined {
    for (const child of childrenOf(parent)) {
      const found = contentOf(child).id === id ? child : this.find(id, child);

      if (found !== undefined) {
        return found;
      }
    }

    return undefined;
  }

  private select(component: Component | undefined): void {
    this.editor.select(component);
    component?.getView()?.scrollIntoView();
  }

  private titleOf(type: string): string {
    return this.elements.get(type)?.title ?? type;
  }

  private focusSettings(): void {
    if (this.isStyling) {
      this.isStyling = false;
      this.renderPanel();
    }

    (firstControl(this.panel) ?? this.panelHeading())?.focus();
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
    this.texts = new Map();

    if (component === undefined) {
      this.panel.replaceChildren(
        h('h2', { tabindex: -1 }, translate('page')),
        h('p', { class: 'bootcraft-help' }, translate('selectElement')),
        h('div', { class: 'bootcraft-actions' }, this.button('paste')),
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
        { class: 'bootcraft-help' },
        unavailable === null ? (definition?.description ?? '') : translate('unavailableHelp'),
      ),
      this.actions(component),
      ...(unavailable === null && definition !== undefined ? this.settingTabs(component) : []),
    );
  }

  /** Which tab is open stays the same from one element to the next. */
  private isStyling = false;

  private settingTabs(component: Component): HTMLElement[] {
    const { translate } = this.host;
    const { type, styles } = contentOf(component);
    const { styles: allowed = [], children = [] } = this.elements.get(type) ?? {};

    return tabs(
      translate('settings'),
      [
        {
          title: translate('settings'),
          content: [...this.settings(component), ...(children.length === 0 ? [] : this.contentList(component))],
          onShow: () => (this.isStyling = false),
        },
        {
          title: translate('style'),
          content: stylePanel(
            {
              allowed,
              styles,
              size: this.styleSize,
              openGroups: this.openStyles,
              setSize: (size) => this.setStyleSize(size),
              onChange: (name, value) => this.setStyle(component, name, value),
            },
            this.tools(),
          ),
          onShow: () => (this.isStyling = true),
        },
      ],
      this.isStyling ? 1 : 0,
    );
  }

  private readonly openStyles = new Map<string, boolean>();

  /** For every type of element, which groups of settings are open. */
  private readonly openGroups = new Map<string, Map<string, boolean>>();

  private settings(component: Component): HTMLElement[] {
    const { type, props } = contentOf(component);
    const { settings = [], groups = [] } = this.elements.get(type) ?? {};
    const openGroups = this.openGroups.get(type) ?? new Map<string, boolean>();
    this.openGroups.set(type, openGroups);

    const change = (name: string, value: unknown) => this.setSetting(component, name, value);

    if (this.elements.isLocked(type)) {
      const tools = { ...this.tools(), texts: undefined };

      return [
        h('p', { class: 'bootcraft-help' }, this.host.translate('htmlLocked')),
        h(
          'fieldset',
          { class: 'bootcraft-locked', disabled: true },
          ...settingsForm(settings, groups, props, change, tools, openGroups),
        ),
      ];
    }

    return settingsForm(settings, groups, props, change, this.tools(), openGroups);
  }

  private tools(): Tools {
    return {
      schema: this.elements.schema,
      richText: this.richText,
      translate: this.host.translate,
      announce: (message: string) => this.tell(message),
      texts: this.texts,
      design: this.design.design,
      media: this.host.media,
      fields: this.host.fields,
      menus: this.host.navigation?.menus,
    };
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
        { class: 'bootcraft-path' },
        item(this.host.translate('page'), undefined),
        ...parents.map((parent) => item(this.titleOf(contentOf(parent).type), parent)),
      ),
    );
  }

  private actions(component: Component): HTMLElement {
    const index = component.index();
    const { length } = childrenOf(component.parent() as Component);

    return h(
      'div',
      { class: 'bootcraft-actions' },
      this.button('moveUp', { 'aria-disabled': String(index === 0) }),
      this.button('moveDown', { 'aria-disabled': String(index === length - 1) }),
      this.button('duplicate'),
      this.button('copy'),
      this.button('paste'),
      this.button('delete'),
      this.host.library?.addSection === undefined || !this.elements.allows(null, contentOf(component).type)
        ? null
        : h(
            'button',
            { type: 'button', click: () => void this.saveSection(component) },
            this.host.translate('saveSection'),
          ),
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
            { class: 'bootcraft-content' },
            ...children.map((child) =>
              h('li', {}, h('button', { type: 'button', click: () => this.go(child) }, this.labelOf(child))),
            ),
          ),
        ];
  }

  /** The title of an element, with the beginning of its text to tell it from others. */
  private labelOf(component: Component): string {
    const { type, props, styles } = contentOf(component);
    // A text that is still the default, such as that of a button, does not tell one element from another.
    const setting = this.elements
      .get(type)
      ?.settings.find(
        (item) =>
          (item.type === 'text' || item.type === 'richText') &&
          !item.responsive &&
          ![item.default, '', undefined].includes(props[item.name]),
      );
    const text = setting === undefined ? '' : String(props[setting.name]);
    const plain = setting?.type === 'richText' ? (parse(text).textContent ?? '') : text;
    const short = [...plain.trim()].slice(0, 40).join('');

    const label = short === '' ? this.titleOf(type) : `${this.titleOf(type)}: ${short}`;
    const { schema } = this.elements;
    const size = breakpointFor(DEVICES[this.deviceSelect.value as Device], schema);
    const isHidden = valueAt(styles?.visibility, size, schema.breakpoints) === 'hidden';

    return isHidden ? this.host.translate('hiddenHere', label) : label;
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
