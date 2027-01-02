/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { h, uniqueId } from './dom';
import { iconControl } from './icon-control';
import { tableControl } from './table-control';
import type { FieldValue, MediaLibrary, Navigation, Translate } from './host';
import { embedControl, mediaControl } from './media-control';
import { defaults } from './page';
import type { RichText } from './rich-text';
import { richTextControl } from './rich-text-control';
import type { Design, Group, Link, MediaFile, Props, Schema, Setting } from './schema';
import { GLOBAL } from './styles';
import { applies, byName } from './template';

/** What the preview needs from the control of a text, so that both show the same while somebody writes there. */
export interface TextControl {
  show(value: string): void;
  /** Formatted text: the buttons of the control now work in this part of the preview. null: no longer. */
  writeIn?(area: HTMLElement | null): void;
}

export interface Tools {
  schema: Schema;
  richText: RichText;
  translate: Translate;
  /** Tells screen readers and everyone else what has just happened. */
  announce(message: string): void;
  /** The controls of all texts that are not in a list, by the name of their setting. */
  texts?: Map<string, TextControl> | undefined;
  /** The global colours and fonts to choose from. */
  design?: Design | undefined;
  /** The files of the website. */
  media?: MediaLibrary | undefined;
  /** The custom fields to choose from. */
  fields?: FieldValue[] | undefined;
  /** The menus to choose from. */
  menus?: Navigation['menus'] | undefined;
}

type Change = (value: unknown) => void;

const BASE = 'base';

/**
 * The controls for several settings, in their groups. A setting that has no effect at the moment is hidden, but keeps
 * its value.
 *
 * @param openGroups Which groups are open. It is updated, so that they stay as the user has left them.
 */
export function settingsForm(
  settings: Setting[],
  groups: Group[],
  values: Props,
  onChange: (name: string, value: unknown) => void,
  tools: Tools,
  openGroups = new Map<string, boolean>(),
): HTMLElement[] {
  const current = { ...values };
  const known = byName(settings);
  const rows = settings.map((setting) => {
    const change = (value: unknown) => {
      current[setting.name] = value;
      showNeeded();
      onChange(setting.name, value);
    };

    const element = settingControl(setting, current[setting.name], change, tools);
    element.dataset.setting = setting.name;

    return { setting, element };
  });
  const rowsOf = (group?: string) => rows.filter(({ setting }) => setting.group === group);
  const sections = groups.map(({ name, title }, i) => {
    const isOpen = openGroups.get(name) ?? (i === 0 && rowsOf().length === 0);
    const element = h(
      'details',
      { class: 'bootcraft-group', open: isOpen, toggle: () => openGroups.set(name, element.open) },
      h('summary', {}, title),
      ...rowsOf(name).map((row) => row.element),
    );

    return { name, element };
  });

  function showNeeded(): void {
    for (const { setting, element } of rows) {
      element.hidden = setting.if !== undefined && !applies(setting.if, known, current, tools.richText);
    }

    for (const { name, element } of sections) {
      element.hidden = rowsOf(name).every((row) => row.element.hidden);
    }
  }

  showNeeded();

  return [...rowsOf().map((row) => row.element), ...sections.map(({ element }) => element)];
}

/**
 * The control for one setting, with its label and description. It calls onChange with the complete new value.
 */
export function settingControl(setting: Setting, value: unknown, onChange: Change, tools: Tools): HTMLElement {
  const help = h('p', { class: 'bootcraft-help', id: uniqueId() }, setting.description);

  if (setting.control === 'table') {
    return tableControl(setting, value as Props[], onChange, tools, help);
  }

  if (setting.type === 'list') {
    return list(setting, value as Props[], onChange, tools, help);
  }

  if (!setting.responsive) {
    return h(
      'div',
      { class: 'bootcraft-setting' },
      field(setting, setting.title, value, onChange, tools, help.id),
      help,
    );
  }

  const values = { ...(value as Record<string, unknown>) };
  const change = (breakpoint: string) => (single: unknown) => {
    values[breakpoint] = single;

    // Without the sizes that have no value, and in the order in which the server stores them.
    const sizes = tools.schema.breakpoints.filter((name) => values[name] !== undefined);
    onChange(Object.fromEntries(sizes.map((name) => [name, values[name]])));
  };
  const larger = tools.schema.breakpoints.filter((breakpoint) => breakpoint !== BASE);

  return h(
    'fieldset',
    { class: 'bootcraft-setting', 'aria-describedby': help.id },
    h('legend', {}, setting.title),
    field(setting, tools.translate('allScreens'), values[BASE], change(BASE), tools),
    h(
      'details',
      { open: larger.some((breakpoint) => breakpoint in values) },
      h('summary', {}, tools.translate('largerScreens')),
      ...larger.map((breakpoint) => {
        const label = tools.translate('screenFrom', String(tools.schema.widths[breakpoint]));

        return optionalField(setting, label, values[breakpoint], change(breakpoint), tools);
      }),
    ),
    help,
  );
}

function field(
  setting: Setting,
  label: string,
  value: unknown,
  onChange: Change,
  tools: Tools,
  describedBy?: string,
): HTMLElement {
  switch (setting.type) {
    case 'choice':
      return setting.control === 'buttons'
        ? buttons(setting, label, value, onChange, describedBy)
        : select(setting, label, value, onChange, describedBy);
    case 'integer':
      return integer(setting, label, value, onChange, tools, describedBy);
    case 'boolean':
      return checkbox(label, value === true, onChange, describedBy);
    case 'link':
      return link(label, value as Link, onChange, tools, describedBy);
    case 'color':
      return color(label, String(value), onChange, tools, describedBy);
    case 'image':
    case 'file': {
      const kind = setting.accept ?? 'image';
      const sameSite = setting.type === 'file' || setting.sameSite === true;

      return mediaControl(kind, label, value as MediaFile, onChange, tools, sameSite, describedBy);
    }
    case 'icon':
      return iconControl(label, String(value), onChange, tools, describedBy);
    case 'field':
      return customField(label, String(value), onChange, tools, describedBy);
    case 'menu':
      return menu(label, String(value), onChange, tools, describedBy);
    case 'embed':
      return embedControl(label, String(value), onChange, tools, describedBy);
    case 'html':
      return code(setting, label, String(value), onChange, describedBy);
    case 'richText':
      return richTextControl(setting, label, String(value), onChange, tools, describedBy);
    default:
      return text(setting, label, String(value), onChange, tools, describedBy);
  }
}

/**
 * For larger screens, where a value may also be left out. The control then gives undefined.
 */
function optionalField(setting: Setting, label: string, value: unknown, onChange: Change, tools: Tools): HTMLElement {
  if (setting.type === 'choice') {
    return select(setting, label, value, onChange, undefined, tools.translate('sameAsSmaller'));
  }

  const start = value ?? (setting.default as Record<string, unknown>)[BASE];
  let last = start;
  const control = field(
    setting,
    label,
    start,
    (next) => {
      last = next;
      onChange(next);
    },
    tools,
  );
  control.hidden = value === undefined;

  return h(
    'div',
    {},
    checkbox(`${label}: ${tools.translate('ownValue')}`, value !== undefined, (isOwn) => {
      control.hidden = isOwn !== true;
      onChange(isOwn === true ? last : undefined);
    }),
    control,
  );
}

function text(
  setting: Setting,
  label: string,
  value: string,
  onChange: Change,
  tools: Tools,
  describedBy?: string,
): HTMLElement {
  const input = h('input', {
    type: 'text',
    id: uniqueId(),
    maxlength: setting.maxLength,
    'aria-describedby': describedBy,
    input: () => onChange(input.value),
  });
  input.value = value;
  tools.texts?.set(setting.name, {
    show: (next) => {
      input.value = next;
    },
  });

  return labelled(label, input);
}

/** Raw HTML. The tab key goes to the next field, as everywhere else. */
function code(setting: Setting, label: string, value: string, onChange: Change, describedBy?: string): HTMLElement {
  const input = h('textarea', {
    class: 'bootcraft-code',
    id: uniqueId(),
    rows: 12,
    maxlength: setting.maxLength,
    spellcheck: 'false',
    autocomplete: 'off',
    autocapitalize: 'off',
    'aria-describedby': describedBy,
    input: () => onChange(input.value),
  });
  input.value = value;

  return labelled(label, input);
}

/**
 * @param inherited If this is given, the field may be empty. onChange then gets "". It shows this text instead.
 */
export function integer(
  setting: Setting,
  label: string,
  value: unknown,
  onChange: Change,
  tools: Tools,
  describedBy?: string,
  inherited?: string,
): HTMLElement {
  const { min = 0, max = 0 } = setting;
  const isSlider = setting.control === 'slider';
  const error = errorText();
  // Screen readers know the value from the slider itself.
  const shown = h('output', { 'aria-hidden': 'true' }, String(value));
  const input = h('input', {
    type: isSlider ? 'range' : 'number',
    id: uniqueId(),
    min,
    max,
    step: 1,
    placeholder: inherited,
    'aria-describedby': [describedBy, error.id].filter(Boolean).join(' '),
    input: () => {
      const number = input.valueAsNumber;
      // While somebody types something like "-", the value is empty, too.
      const isEmpty = inherited !== undefined && input.value === '' && !input.validity.badInput;
      const isValid = isEmpty || (Number.isInteger(number) && number >= min && number <= max);
      shown.textContent = input.value;
      showError(input, error, isValid ? '' : tools.translate('notNumber', String(min), String(max)));

      if (isValid) {
        onChange(isEmpty ? '' : number);
      }
    },
  });
  input.value = String(value);

  if (!isSlider) {
    return h('div', {}, labelled(label, input), error);
  }

  return h(
    'div',
    { class: 'bootcraft-field' },
    h('label', { class: 'bootcraft-label', for: input.id }, label),
    h('div', { class: 'bootcraft-slider' }, input, shown),
    error,
  );
}

function checkbox(label: string, value: boolean, onChange: Change, describedBy?: string): HTMLElement {
  const input = h('input', {
    type: 'checkbox',
    'aria-describedby': describedBy,
    change: () => onChange(input.checked),
  });
  input.checked = value;

  return h('label', { class: 'bootcraft-check' }, input, label);
}

/** Options are told apart by their position, because the values 1 and "1" are not the same. */
export function select(
  setting: Setting,
  label: string,
  value: unknown,
  onChange: Change,
  describedBy?: string,
  nothing?: string,
): HTMLElement {
  const options = setting.options ?? [];
  const input = h(
    'select',
    {
      id: uniqueId(),
      'aria-describedby': describedBy,
      change: () => onChange(options[Number(input.value || -1)]?.value),
    },
    nothing === undefined ? null : h('option', { value: '' }, nothing),
    ...options.map((option, i) => h('option', { value: i }, option.title)),
  );
  const index = options.findIndex((option) => option.value === value);
  input.value = index < 0 ? '' : String(index);

  return labelled(label, input);
}

/** One of the custom fields of the article. */
function customField(label: string, value: string, onChange: Change, tools: Tools, describedBy?: string): HTMLElement {
  const { fields, translate } = tools;
  const note = fields === undefined ? 'noFieldsHere' : fields.length === 0 ? 'noFields' : null;
  const texts = { choose: translate('chooseField'), missing: translate('fieldMissing', value) };

  return byNameControl(label, value, onChange, fields ?? [], texts, note === null ? '' : translate(note), describedBy);
}

/** One of the menus of the website. */
function menu(label: string, value: string, onChange: Change, tools: Tools, describedBy?: string): HTMLElement {
  const { menus = [], translate } = tools;
  const texts = { choose: translate('chooseMenu'), missing: translate('menuMissing', value) };

  return byNameControl(label, value, onChange, menus, texts, menus.length > 0 ? '' : translate('noMenus'), describedBy);
}

/** Something that the CMS knows by a name. A name that is not among them stays until somebody chooses another one. */
function byNameControl(
  label: string,
  value: string,
  onChange: Change,
  all: { name: string; title: string }[],
  texts: { choose: string; missing: string },
  note: string,
  describedBy?: string,
): HTMLElement {
  const isMissing = value !== '' && all.every(({ name }) => name !== value);
  const input = h(
    'select',
    { id: uniqueId(), 'aria-describedby': describedBy, change: () => onChange(input.value) },
    h('option', { value: '' }, texts.choose),
    ...all.map(({ name, title }) => h('option', { value: name }, title)),
    isMissing ? h('option', { value }, texts.missing) : null,
  );
  input.value = value;

  return h('div', {}, labelled(label, input), note === '' ? null : h('p', { class: 'bootcraft-help' }, note));
}

function buttons(setting: Setting, label: string, value: unknown, onChange: Change, describedBy?: string): HTMLElement {
  const name = uniqueId();
  const id = uniqueId();

  return h(
    'div',
    { class: 'bootcraft-field', role: 'radiogroup', 'aria-labelledby': id, 'aria-describedby': describedBy },
    h('span', { class: 'bootcraft-label', id }, label),
    h(
      'div',
      { class: 'bootcraft-buttons' },
      ...(setting.options ?? []).map((option) =>
        h(
          'label',
          {},
          h('input', {
            type: 'radio',
            name,
            checked: option.value === value,
            change: () => onChange(option.value),
          }),
          h('span', {}, option.title),
        ),
      ),
    ),
  );
}

/**
 * An address that is not allowed is kept, so that nothing the user typed gets lost. It is marked here, does not
 * become a link in the preview, and the server refuses it with a message.
 */
function link(label: string, value: Link, onChange: Change, tools: Tools, describedBy?: string): HTMLElement {
  const current = { ...value };
  const error = errorText();
  const check = () =>
    showError(input, error, tools.richText.isSafeUrl(current.url) ? '' : tools.translate('unsafeUrl'));
  const input = h('input', {
    type: 'text',
    inputmode: 'url',
    id: uniqueId(),
    spellcheck: 'false',
    autocomplete: 'off',
    'aria-describedby': [describedBy, error.id].filter(Boolean).join(' '),
    input: () => {
      current.url = input.value.trim();
      check();
      onChange({ ...current });
    },
  });
  input.value = current.url;
  check();

  return h(
    'div',
    {},
    labelled(label, input),
    error,
    checkbox(tools.translate('linkNewTab'), current.newTab, (newTab) => {
      current.newTab = newTab === true;
      onChange({ ...current });
    }),
  );
}

/**
 * A field for the code of a colour, which can be empty, next to the colour picker of the browser, which cannot. If the
 * website has global colours, one of them can be chosen instead.
 *
 * @param placeholder What applies if it is empty.
 */
export function color(
  label: string,
  value: string,
  onChange: Change,
  tools: Tools,
  describedBy?: string,
  placeholder = tools.translate('siteColor'),
): HTMLElement {
  const { translate, design } = tools;
  const isValid = new RegExp(tools.schema.colorPattern);
  const error = errorText();
  const input = h('input', {
    type: 'text',
    id: uniqueId(),
    maxlength: 7,
    spellcheck: 'false',
    autocomplete: 'off',
    placeholder,
    'aria-describedby': [describedBy, error.id].filter(Boolean).join(' '),
    input: () => {
      const typed = fullColor(input.value);
      showError(input, error, isValid.test(typed) ? '' : translate('invalidColor'));

      if (isValid.test(typed)) {
        picker.value = typed || NO_COLOR;
        onChange(typed);
      }
    },
  });
  const picker = h('input', {
    type: 'color',
    'aria-label': `${label}: ${translate('pickColor')}`,
    input: () => {
      input.value = picker.value;
      showError(input, error, '');
      onChange(picker.value);
    },
  });
  const own = h('div', { class: 'bootcraft-color' }, picker, input);
  const isGlobal = value.startsWith(GLOBAL);

  if (!isGlobal) {
    input.value = value;
    picker.value = value || NO_COLOR;
  }

  const colors = design?.colors ?? [];

  if (colors.length === 0 && !isGlobal) {
    return h(
      'div',
      { class: 'bootcraft-field' },
      h('label', { class: 'bootcraft-label', for: input.id }, label),
      own,
      error,
    );
  }

  const valueOf = (chosen: string) => colors.find(({ id }) => chosen === `${GLOBAL}${id}`)?.value;
  const swatch = h('span', { class: 'bootcraft-swatch', 'aria-hidden': 'true' });
  const choice = h(
    'select',
    {
      id: uniqueId(),
      'aria-describedby': describedBy,
      change: () => {
        if (choice.value === '') {
          // The user probably wants to change the one that was there a little.
          input.value = valueOf(last) ?? '';
          picker.value = input.value || NO_COLOR;
          showError(input, error, '');
        }

        last = choice.value;
        show();
        onChange(choice.value || input.value);
      },
    },
    h('option', { value: '' }, translate('ownColor')),
    ...colors.map(({ id, title }) => h('option', { value: `${GLOBAL}${id}` }, title)),
    isGlobal && valueOf(value) === undefined ? h('option', { value }, translate('deletedColor')) : null,
  );
  let last = isGlobal ? value : '';
  choice.value = last;
  input.setAttribute('aria-label', `${label}: ${translate('ownColor')}`);

  const show = () => {
    own.hidden = choice.value !== '';
    swatch.hidden = choice.value === '';
    swatch.style.backgroundColor = valueOf(choice.value) ?? '';
  };
  show();

  return h(
    'div',
    { class: 'bootcraft-field' },
    h('label', { class: 'bootcraft-label', for: choice.id }, label),
    h('div', { class: 'bootcraft-color' }, swatch, choice),
    own,
    error,
  );
}

/** What the colour picker shows if there is no colour. */
const NO_COLOR = '#ffffff';

/** People also write colours without # and with three digits. */
function fullColor(typed: string): string {
  const digits = typed.trim().toLowerCase().replace(/^#/, '');
  const all = digits.length === 3 ? digits.replace(/./g, '$&$&') : digits;

  return all === '' ? '' : `#${all}`;
}

interface Entry {
  value: Props;
  element: HTMLDetailsElement;
  title: HTMLElement;
  up: HTMLElement;
  down: HTMLElement;
}

/**
 * A list of entries that can be opened, moved, copied and deleted. The entries keep their controls when they move, so
 * nothing that is open or half typed gets lost.
 */
function list(setting: Setting, value: Props[], onChange: Change, tools: Tools, help: HTMLElement): HTMLElement {
  const { translate } = tools;
  const { title: itemTitle = '', settings = [] } = setting.item ?? {};
  const max = setting.maxItems ?? 0;
  const naming = settings.find((item) => item.type === 'text' && !item.responsive);
  const entries: Entry[] = [];

  const items = h('ol', { class: 'bootcraft-items' });
  const add = h(
    'button',
    { type: 'button', click: () => insert(entries.length, defaults(settings)) },
    translate('addElement', itemTitle),
  );
  const full = h('p', { class: 'bootcraft-help', hidden: true }, translate('maxItems', String(max)));

  function entry(props: Props): Entry {
    const action = (text: string, click: () => void) => h('button', { type: 'button', click }, text);
    const title = h('span');
    const up = action(translate('moveUp'), () => move(made, -1, up));
    const down = action(translate('moveDown'), () => move(made, 1, down));
    const change = (name: string, next: unknown) => {
      made.value = { ...made.value, [name]: next };
      changed();
    };
    const made: Entry = {
      value: props,
      title,
      up,
      down,
      element: h(
        'details',
        { class: 'bootcraft-item' },
        h('summary', {}, title),
        h(
          'div',
          { class: 'bootcraft-actions' },
          up,
          down,
          action(translate('duplicate'), () => insert(entries.indexOf(made) + 1, structuredClone(made.value))),
          action(translate('delete'), () => remove(made)),
        ),
        ...settingsForm(settings, [], props, change, { ...tools, texts: undefined }),
      ),
    };

    return made;
  }

  function insert(at: number, props: Props): void {
    if (entries.length >= max) {
      return;
    }

    const made = entry(props);
    // Before it is on the page. Chrome does not focus anything in an entry that has just been opened.
    made.element.open = true;
    entries.splice(at, 0, made);
    arrange();
    changed();
    firstControl(made.element)?.focus();
    tools.announce(translate('addedElement', itemTitle));
  }

  function move(moved: Entry, by: number, button: HTMLElement): void {
    const from = entries.indexOf(moved);

    if (from + by >= 0 && from + by < entries.length) {
      entries.splice(from, 1);
      entries.splice(from + by, 0, moved);
      arrange();
      changed();
      button.focus();
    }
  }

  function remove(removed: Entry): void {
    const at = entries.indexOf(removed);
    entries.splice(at, 1);
    arrange();
    changed();
    (entries[at] ?? entries[at - 1])?.element.querySelector('summary')?.focus();

    if (entries.length === 0) {
      add.focus();
    }

    tools.announce(translate('deletedElement', itemTitle));
  }

  function arrange(): void {
    items.replaceChildren(...entries.map(({ element }) => h('li', {}, element)));
    items.hidden = entries.length === 0;
    entries.forEach(({ up, down }, i) => {
      up.setAttribute('aria-disabled', String(i === 0));
      down.setAttribute('aria-disabled', String(i === entries.length - 1));
    });
    add.setAttribute('aria-disabled', String(entries.length >= max));
    full.hidden = entries.length < max;
    showTitles();
  }

  function showTitles(): void {
    entries.forEach(({ value: props, title }, i) => {
      const name = naming === undefined ? '' : String(props[naming.name]).trim();
      title.textContent = `${i + 1}. ${name || itemTitle}`;
    });
  }

  function changed(): void {
    showTitles();
    onChange(entries.map((item) => item.value));
  }

  entries.push(...value.map(entry));
  arrange();

  return h(
    'fieldset',
    { class: 'bootcraft-setting', 'aria-describedby': help.id },
    h('legend', {}, setting.title),
    help,
    items,
    add,
    full,
  );
}

/** Where typing starts. In front of a formatted text, the text editor has its own buttons. */
export function firstControl(container: HTMLElement): HTMLElement | undefined {
  return [...container.querySelectorAll<HTMLElement>('input, select, textarea, [contenteditable]')].find((control) => {
    const closed = control.closest('details:not([open])');

    if (control.matches(':disabled')) {
      return false;
    }

    return (
      control.closest('.bootcraft-text-tools, [hidden]') === null && (closed === null || !container.contains(closed))
    );
  });
}

export function labelled(label: string, input: HTMLElement): HTMLElement {
  return h('div', { class: 'bootcraft-field' }, h('label', { class: 'bootcraft-label', for: input.id }, label), input);
}

export function errorText(): HTMLElement {
  return h('p', { class: 'bootcraft-error', id: uniqueId(), hidden: true });
}

export function showError(input: HTMLElement, error: HTMLElement, message: string): void {
  input.setAttribute('aria-invalid', String(message !== ''));
  error.textContent = message;
  error.hidden = message === '';
}
