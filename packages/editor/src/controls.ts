/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { h, uniqueId } from './dom';
import type { Translate } from './host';
import type { RichText } from './rich-text';
import { richTextControl } from './rich-text-control';
import type { Link, Schema, Setting } from './schema';

export interface Tools {
  schema: Schema;
  richText: RichText;
  translate: Translate;
}

type Change = (value: unknown) => void;

/** Bootstrap's screen sizes in px. */
const WIDTHS: Record<string, number> = { sm: 576, md: 768, lg: 992, xl: 1200, xxl: 1400 };

const BASE = 'base';

/**
 * The control for one setting, with its label and description. It calls onChange with the complete new value.
 */
export function settingControl(setting: Setting, value: unknown, onChange: Change, tools: Tools): HTMLElement {
  const help = h('p', { class: 'sfpb-help', id: uniqueId() }, setting.description);

  if (!setting.responsive) {
    return h('div', { class: 'sfpb-setting' }, field(setting, setting.title, value, onChange, tools, help.id), help);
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
    { class: 'sfpb-setting', 'aria-describedby': help.id },
    h('legend', {}, setting.title),
    field(setting, tools.translate('allScreens'), values[BASE], change(BASE), tools),
    h(
      'details',
      { open: larger.some((breakpoint) => breakpoint in values) },
      h('summary', {}, tools.translate('largerScreens')),
      ...larger.map((breakpoint) => {
        const label = tools.translate('screenFrom', String(WIDTHS[breakpoint]));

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
    case 'richText':
      return richTextControl(label, String(value), onChange, tools, describedBy);
    default:
      return text(setting, label, String(value), onChange, describedBy);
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

function text(setting: Setting, label: string, value: string, onChange: Change, describedBy?: string): HTMLElement {
  const input = h('input', {
    type: 'text',
    id: uniqueId(),
    maxlength: setting.maxLength,
    'aria-describedby': describedBy,
    input: () => onChange(input.value),
  });
  input.value = value;

  return labelled(label, input);
}

function integer(
  setting: Setting,
  label: string,
  value: unknown,
  onChange: Change,
  tools: Tools,
  describedBy?: string,
): HTMLElement {
  const { min = 0, max = 0 } = setting;
  const error = errorText();
  const input = h('input', {
    type: setting.control === 'slider' ? 'range' : 'number',
    id: uniqueId(),
    min,
    max,
    step: 1,
    'aria-describedby': [describedBy, error.id].filter(Boolean).join(' '),
    input: () => {
      const number = input.valueAsNumber;
      const isValid = Number.isInteger(number) && number >= min && number <= max;
      showError(input, error, isValid ? '' : tools.translate('notNumber', String(min), String(max)));

      if (isValid) {
        onChange(number);
      }
    },
  });
  input.value = String(value);

  return h('div', {}, labelled(label, input), error);
}

function checkbox(label: string, value: boolean, onChange: Change, describedBy?: string): HTMLElement {
  const input = h('input', {
    type: 'checkbox',
    'aria-describedby': describedBy,
    change: () => onChange(input.checked),
  });
  input.checked = value;

  return h('label', { class: 'sfpb-check' }, input, label);
}

/** Options are told apart by their position, because the values 1 and "1" are not the same. */
function select(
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

function buttons(setting: Setting, label: string, value: unknown, onChange: Change, describedBy?: string): HTMLElement {
  const name = uniqueId();
  const id = uniqueId();

  return h(
    'div',
    { class: 'sfpb-field', role: 'radiogroup', 'aria-labelledby': id, 'aria-describedby': describedBy },
    h('span', { class: 'sfpb-label', id }, label),
    h(
      'div',
      { class: 'sfpb-buttons' },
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

function labelled(label: string, input: HTMLElement): HTMLElement {
  return h('div', { class: 'sfpb-field' }, h('label', { class: 'sfpb-label', for: input.id }, label), input);
}

function errorText(): HTMLElement {
  return h('p', { class: 'sfpb-error', id: uniqueId(), hidden: true });
}

function showError(input: HTMLElement, error: HTMLElement, message: string): void {
  input.setAttribute('aria-invalid', String(message !== ''));
  error.textContent = message;
  error.hidden = message === '';
}
