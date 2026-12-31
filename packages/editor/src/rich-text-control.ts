/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Tools } from './controls';
import type { Setting } from './schema';
import { h, uniqueId } from './dom';
import { escape, fromClipboard } from './rich-text';

const BLOCKS = 'p, h2, h3, h4, h5, h6, ul, ol, blockquote, pre';

/**
 * A small text editor for the settings panel. What the browser makes of the typing is always cleaned before it goes
 * anywhere. The value only changes when the user changes something.
 */
export function richTextControl(
  setting: Setting,
  label: string,
  value: string,
  onChange: (value: string) => void,
  { richText, translate, texts }: Tools,
  describedBy?: string,
): HTMLElement {
  const id = uniqueId();
  let selection: Range | null = null;

  const own = h('div', {
    class: 'bootcraft-text-area',
    contenteditable: 'true',
    role: 'textbox',
    'aria-multiline': 'true',
    'aria-labelledby': id,
    'aria-describedby': describedBy,
  });
  own.innerHTML = richText.clean(value);

  /** Where the user writes: here, or in the preview. That is another document. */
  let area: HTMLElement = own;
  listen(own);

  function listen(target: HTMLElement): void {
    target.addEventListener('input', () => changed());
    target.addEventListener('keyup', () => showState());
    target.addEventListener('mouseup', () => showState());
    target.addEventListener('focus', () => start());
    target.addEventListener('paste', (event) => {
      event.preventDefault();
      const html = event.clipboardData?.getData('text/html') ?? '';
      const plain = event.clipboardData?.getData('text/plain') ?? '';

      if (html !== '') {
        command('insertHTML', richText.clean(fromClipboard(html)));
      } else {
        command('insertText', plain);
      }
    });
    target.addEventListener('drop', (event) => event.preventDefault());
    target.addEventListener('click', (event) => event.preventDefault());
  }

  function command(name: string, argument?: string): void {
    area.ownerDocument.execCommand(name, false, argument);
  }

  /** Without this, browsers put the first line outside of a paragraph. */
  function start(): void {
    command('defaultParagraphSeparator', 'p');

    if (area.childNodes.length === 0) {
      const paragraph = h('p', {}, h('br'));
      area.append(paragraph);
      area.ownerDocument.getSelection()?.collapse(paragraph, 0);
    }
  }

  function changed(): void {
    onChange(richText.isEmpty(area.innerHTML) ? '' : richText.clean(inParagraphs(area).innerHTML));
    showState();
  }

  function run(name: string, argument?: string): void {
    area.focus();
    command(name, argument);
    changed();
  }

  function toggleList(name: string): void {
    const isOn = area.ownerDocument.queryCommandState(name);

    area.focus();

    if (isOn) {
      command(name);
      run('formatBlock', '<p>');

      return;
    }

    const typed = textBeforeCursor(area);
    command(name);

    // Chrome and Safari leave the new list inside its old paragraph. Chrome moves the cursor to the start of the line, and
    // Safari loses it when the list comes out.
    const cursor = area.ownerDocument.getSelection();
    const { anchorNode, anchorOffset = 0, focusNode, focusOffset = 0 } = cursor ?? {};
    area.querySelectorAll(':scope > p > :is(ul, ol)').forEach((list) => list.parentElement?.replaceWith(list));

    // Only if it is lost, because setting it makes Chrome forget that bold was just switched off.
    if (anchorNode != null && focusNode != null && !area.ownerDocument.queryCommandState(name)) {
      cursor?.setBaseAndExtent(anchorNode, anchorOffset, focusNode, focusOffset);
    }

    if (typed > 0) {
      setCursor(area, typed);
    }

    changed();
  }

  function setStyle(tag: string): void {
    area.focus();

    // A heading or quote cannot be part of a list item here.
    for (const name of ['insertUnorderedList', 'insertOrderedList']) {
      if (area.ownerDocument.queryCommandState(name)) {
        command(name);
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
  const error = h('p', { class: 'bootcraft-error', role: 'alert' });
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
  const note = h('p', { class: 'bootcraft-help', hidden: true }, translate('writingOnPage'));
  const linkForm = h(
    'div',
    { class: 'bootcraft-link', hidden: true, keydown: onLinkKey },
    h('label', { class: 'bootcraft-label', for: url.id }, translate('linkUrl')),
    url,
    error,
    h('label', { class: 'bootcraft-check' }, newTab, translate('linkNewTab')),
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
    const element = node?.nodeType === Node.ELEMENT_NODE ? (node as Element) : node?.parentElement;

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
    const current = area.ownerDocument.getSelection();

    if (current !== null && current.rangeCount > 0 && area.contains(current.anchorNode)) {
      selection = current.getRangeAt(0).cloneRange();
    }
  }

  function restore(): void {
    area.focus();

    if (selection !== null) {
      const range = area.ownerDocument.createRange();
      const link = currentLink();

      if (link !== null) {
        range.selectNode(link);
      } else {
        range.setStart(selection.startContainer, selection.startOffset);
        range.setEnd(selection.endContainer, selection.endOffset);
      }

      area.ownerDocument.getSelection()?.removeAllRanges();
      area.ownerDocument.getSelection()?.addRange(range);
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
      command('insertHTML', `<a href="${escape(address)}">${escape(address)}</a>`);
    } else if (link === null) {
      command('createLink', address);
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
    command('unlink');
    showLink(false);
    changed();
  }

  function showState(): void {
    for (const { button, command } of actions) {
      button.setAttribute('aria-pressed', String(area.ownerDocument.queryCommandState(command)));
    }

    const block = area.ownerDocument.queryCommandValue('formatBlock').toLowerCase();
    style.value = [...style.options].some((option) => option.value === block) ? block : 'p';
  }

  texts?.set(setting.name, {
    show: (next) => {
      own.innerHTML = richText.clean(next);
    },
    writeIn: (target) => {
      selection = null;
      showLink(false);
      area = target ?? own;
      own.hidden = target !== null;
      note.hidden = target === null;

      if (target !== null) {
        listen(target);
      }
    },
  });

  return h(
    'div',
    { class: 'bootcraft-field' },
    h('span', { class: 'bootcraft-label', id }, label),
    h(
      'div',
      { class: 'bootcraft-text-tools', role: 'group', 'aria-labelledby': id },
      style,
      ...actions.map(({ button }) => button),
      linkButton,
    ),
    linkForm,
    note,
    own,
  );
}

/**
 * Makes the top level a list of blocks: loose text gets a paragraph, and a list that is inside a paragraph comes out.
 */
function inParagraphs(area: HTMLElement): HTMLElement {
  // The preview is another window, whose nodes "instanceof" does not know.
  const copy = document.importNode(area, true);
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
  // Safari leaves an empty list behind a text that was pasted over it.
  copy.querySelectorAll('ul, ol').forEach((list) => list.textContent?.trim() === '' && list.remove());

  return copy;
}

/** Drawn by the style sheet, because screen readers get the name of the button. */
function icon(text: string): HTMLElement {
  return h('span', { class: 'bootcraft-icon', 'data-icon': text });
}

/** How much text there is before the cursor. 0 if the cursor is at the start of a line, or if text is selected. */
function textBeforeCursor(area: HTMLElement): number {
  const { anchorNode, anchorOffset, isCollapsed } = area.ownerDocument.getSelection() as Selection;

  if (!isCollapsed || anchorOffset === 0 || anchorNode?.nodeType !== Node.TEXT_NODE) {
    return 0;
  }

  const range = area.ownerDocument.createRange();
  range.setStart(area, 0);
  range.setEnd(anchorNode, anchorOffset);

  return range.toString().length;
}

function setCursor(area: HTMLElement, position: number): void {
  const texts = area.ownerDocument.createTreeWalker(area, NodeFilter.SHOW_TEXT);
  let before = 0;

  while (texts.nextNode() !== null) {
    const text = texts.currentNode as Text;

    if (before + text.length >= position) {
      area.ownerDocument.getSelection()?.collapse(text, position - before);

      return;
    }

    before += text.length;
  }
}

function isBlank(node: Node): boolean {
  return node instanceof Text && node.data.trim() === '';
}
