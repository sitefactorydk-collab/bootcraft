/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Tools } from './controls';
import { h, uniqueId } from './dom';
import { escape, fromClipboard } from './rich-text';

const BLOCKS = 'p, h2, h3, h4, h5, h6, ul, ol, blockquote, pre';

/**
 * A small text editor for the settings panel. What the browser makes of the typing is always cleaned before it goes
 * anywhere. The value only changes when the user changes something.
 */
export function richTextControl(
  label: string,
  value: string,
  onChange: (value: string) => void,
  { richText, translate }: Tools,
  describedBy?: string,
): HTMLElement {
  const id = uniqueId();
  let selection: Range | null = null;

  const area = h('div', {
    class: 'sfpb-text-area',
    contenteditable: 'true',
    role: 'textbox',
    'aria-multiline': 'true',
    'aria-labelledby': id,
    'aria-describedby': describedBy,
    input: () => changed(),
    keyup: () => showState(),
    mouseup: () => showState(),
    focus: () => start(),
    paste: (event: ClipboardEvent) => {
      event.preventDefault();
      const html = event.clipboardData?.getData('text/html') ?? '';
      const plain = event.clipboardData?.getData('text/plain') ?? '';

      if (html !== '') {
        document.execCommand('insertHTML', false, richText.clean(fromClipboard(html)));
      } else {
        document.execCommand('insertText', false, plain);
      }
    },
    drop: (event: DragEvent) => event.preventDefault(),
    click: (event: MouseEvent) => event.preventDefault(),
  });
  area.innerHTML = richText.clean(value);

  /** Without this, browsers put the first line outside of a paragraph. */
  function start(): void {
    document.execCommand('defaultParagraphSeparator', false, 'p');

    if (area.childNodes.length === 0) {
      const paragraph = h('p', {}, h('br'));
      area.append(paragraph);
      getSelection()?.collapse(paragraph, 0);
    }
  }

  function changed(): void {
    onChange(richText.isEmpty(area.innerHTML) ? '' : richText.clean(inParagraphs(area).innerHTML));
    showState();
  }

  function run(command: string, argument?: string): void {
    area.focus();
    document.execCommand(command, false, argument);
    changed();
  }

  function toggleList(command: string): void {
    const isOn = document.queryCommandState(command);

    area.focus();

    if (isOn) {
      document.execCommand(command);
      run('formatBlock', '<p>');

      return;
    }

    const typed = textBeforeCursor(area);
    document.execCommand(command);

    // Chrome leaves the new list inside its old paragraph, and moves the cursor to the start of the line.
    area.querySelectorAll(':scope > p > :is(ul, ol)').forEach((list) => list.parentElement?.replaceWith(list));

    if (typed > 0) {
      setCursor(area, typed);
    }

    changed();
  }

  function setStyle(tag: string): void {
    area.focus();

    // A heading or quote cannot be part of a list item here.
    for (const command of ['insertUnorderedList', 'insertOrderedList']) {
      if (document.queryCommandState(command)) {
        document.execCommand(command);
      }
    }

    run('formatBlock', `<${tag}>`);
  }

  const action = (name: string, content: Node, command: string) => {
    const button = h(
      'button',
      {
        type: 'button',
        title: name,
        'aria-label': name,
        'aria-pressed': 'false',
        // Keeps the selection in the text.
        mousedown: (event: MouseEvent) => event.preventDefault(),
        click: () => (command.endsWith('List') ? toggleList(command) : run(command)),
      },
      content,
    );

    return { button, command };
  };

  const actions = [
    action(translate('bold'), h('b', {}, 'B'), 'bold'),
    action(translate('italic'), h('i', {}, 'I'), 'italic'),
    action(translate('bulletList'), icon('•'), 'insertUnorderedList'),
    action(translate('numberList'), icon('1.'), 'insertOrderedList'),
  ];

  const style = h(
    'select',
    { 'aria-label': translate('paragraphStyle'), change: () => setStyle(style.value) },
    h('option', { value: 'p' }, translate('paragraph')),
    ...['2', '3', '4', '5', '6'].map((level) => h('option', { value: `h${level}` }, translate('heading', level))),
    h('option', { value: 'blockquote' }, translate('quote')),
  );

  const url = h('input', { type: 'text', inputmode: 'url', id: uniqueId(), autocomplete: 'off', spellcheck: 'false' });
  const newTab = h('input', { type: 'checkbox' });
  const error = h('p', { class: 'sfpb-error', role: 'alert' });
  const linkButton = h(
    'button',
    {
      type: 'button',
      'aria-expanded': 'false',
      mousedown: (event: MouseEvent) => event.preventDefault(),
      click: () => showLink(linkForm.hidden !== false),
    },
    translate('link'),
  );
  const linkForm = h(
    'div',
    { class: 'sfpb-link', hidden: true, keydown: onLinkKey },
    h('label', { class: 'sfpb-label', for: url.id }, translate('linkUrl')),
    url,
    error,
    h('label', { class: 'sfpb-check' }, newTab, translate('linkNewTab')),
    h('button', { type: 'button', click: () => applyLink() }, translate('linkApply')),
    h('button', { type: 'button', click: () => removeLink() }, translate('linkRemove')),
  );

  function onLinkKey(event: KeyboardEvent): void {
    if (event.key === 'Enter' && event.target === url) {
      event.preventDefault();
      applyLink();
    } else if (event.key === 'Escape') {
      showLink(false);
      area.focus();
    }
  }

  function currentLink(): HTMLAnchorElement | null {
    const node = selection?.commonAncestorContainer;
    const element = node instanceof Element ? node : node?.parentElement;

    return element?.closest('a') ?? null;
  }

  function showLink(visible: boolean): void {
    linkForm.hidden = !visible;
    linkButton.setAttribute('aria-expanded', String(visible));
    error.textContent = '';

    if (visible) {
      remember();
      url.value = currentLink()?.getAttribute('href') ?? '';
      newTab.checked = currentLink()?.target === '_blank';
      url.focus();
    }
  }

  /** The selection is lost when the address field gets the focus. */
  function remember(): void {
    const current = getSelection();

    if (current !== null && current.rangeCount > 0 && area.contains(current.anchorNode)) {
      selection = current.getRangeAt(0).cloneRange();
    }
  }

  function restore(): void {
    area.focus();

    if (selection !== null) {
      const range = document.createRange();
      const link = currentLink();

      if (link !== null) {
        range.selectNode(link);
      } else {
        range.setStart(selection.startContainer, selection.startOffset);
        range.setEnd(selection.endContainer, selection.endOffset);
      }

      getSelection()?.removeAllRanges();
      getSelection()?.addRange(range);
    }
  }

  function applyLink(): void {
    const address = url.value.trim();

    if (address === '' || !richText.isSafeUrl(address)) {
      error.textContent = translate('unsafeUrl');

      return;
    }

    const link = currentLink();
    const before = new Set(area.querySelectorAll('a'));
    restore();

    if (link === null && selection?.collapsed !== false) {
      document.execCommand('insertHTML', false, `<a href="${escape(address)}">${escape(address)}</a>`);
    } else if (link === null) {
      document.execCommand('createLink', false, address);
    }

    // A selection over several paragraphs gives several links.
    const made = [...area.querySelectorAll('a')].filter((item) => !before.has(item));

    for (const item of link === null ? made : [link]) {
      item.setAttribute('href', address);
      item.toggleAttribute('target', newTab.checked);

      if (newTab.checked) {
        item.target = '_blank';
      }
    }

    showLink(false);
    changed();
  }

  function removeLink(): void {
    restore();
    document.execCommand('unlink');
    showLink(false);
    changed();
  }

  function showState(): void {
    for (const { button, command } of actions) {
      button.setAttribute('aria-pressed', String(document.queryCommandState(command)));
    }

    const block = document.queryCommandValue('formatBlock').toLowerCase();
    style.value = [...style.options].some((option) => option.value === block) ? block : 'p';
  }

  return h(
    'div',
    { class: 'sfpb-field' },
    h('span', { class: 'sfpb-label', id }, label),
    h(
      'div',
      { class: 'sfpb-text-tools', role: 'group', 'aria-labelledby': id },
      style,
      ...actions.map(({ button }) => button),
      linkButton,
    ),
    linkForm,
    area,
  );
}

/**
 * Makes the top level a list of blocks: loose text gets a paragraph, and a list that is inside a paragraph comes out.
 */
function inParagraphs(area: HTMLElement): HTMLElement {
  const copy = area.cloneNode(true) as HTMLElement;
  let paragraph: HTMLElement | null = null;

  const add = (node: Node): void => {
    const tag = node instanceof Element ? node.localName : '';
    const hasBlocks = node instanceof Element && /^(p|h\d|div)$/.test(tag) && node.querySelector(BLOCKS) !== null;

    if (hasBlocks) {
      paragraph = null;
      [...node.childNodes].forEach(add);
      paragraph = null;
    } else if (tag === 'div') {
      copy.append(h('p', {}, ...node.childNodes));
      paragraph = null;
    } else if ((node instanceof Element && node.matches(BLOCKS)) || (paragraph === null && isBlank(node))) {
      copy.append(node);
      paragraph = null;
    } else {
      if (paragraph === null) {
        paragraph = h('p');
        copy.append(paragraph);
      }

      paragraph.append(node);
    }
  };

  const nodes = [...copy.childNodes];
  copy.replaceChildren();
  nodes.forEach(add);

  return copy;
}

/** Drawn by the style sheet, because screen readers get the name of the button. */
function icon(text: string): HTMLElement {
  return h('span', { class: 'sfpb-icon', 'data-icon': text });
}

/** How much text there is before the cursor. 0 if the cursor is at the start of a line, or if text is selected. */
function textBeforeCursor(area: HTMLElement): number {
  const { anchorNode, anchorOffset, isCollapsed } = getSelection() as Selection;

  if (!isCollapsed || anchorOffset === 0 || !(anchorNode instanceof Text)) {
    return 0;
  }

  const range = document.createRange();
  range.setStart(area, 0);
  range.setEnd(anchorNode, anchorOffset);

  return range.toString().length;
}

function setCursor(area: HTMLElement, position: number): void {
  const texts = document.createTreeWalker(area, NodeFilter.SHOW_TEXT);
  let before = 0;

  while (texts.nextNode() !== null) {
    const text = texts.currentNode as Text;

    if (before + text.length >= position) {
      getSelection()?.collapse(text, position - before);

      return;
    }

    before += text.length;
  }
}

function isBlank(node: Node): boolean {
  return node instanceof Text && node.data.trim() === '';
}
