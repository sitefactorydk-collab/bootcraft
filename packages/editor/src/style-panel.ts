/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Tools } from './controls';
import { color, integer, select } from './controls';
import { h, uniqueId } from './dom';
import { mediaControl } from './media-control';
import type { Setting, Style, Styles, StyleValue } from './schema';
import { GLOBAL, valueAt } from './styles';

const BASE = 'base';

export interface StylePanelOptions {
  /** The names of the styles that the element can have. */
  allowed: string[];
  styles: Styles | undefined;
  /** The screen size that is being changed. */
  size: string;
  /** Which groups are open. It is updated, so that they stay as the user has left them. */
  openGroups: Map<string, boolean>;
  setSize(size: string): void;
  /** undefined takes the value away. */
  onChange(name: string, value: StyleValue | undefined): void;
}

/**
 * The look of an element, for one screen size at a time. A field without a value shows what applies there from the
 * smaller sizes.
 */
export function stylePanel(options: StylePanelOptions, tools: Tools): HTMLElement[] {
  const { translate, schema } = tools;
  const { groups, sets, all } = schema.styles;
  const allowed = all.filter(({ name }) => options.allowed.includes(name));

  const rows = (styles: Style[]): HTMLElement[] => {
    const shown = new Set<string>();

    return styles.flatMap((style): HTMLElement[] => {
      if (style.set === undefined) {
        const help = h('p', { class: 'bootcraft-help', id: uniqueId() }, style.description);

        return [h('div', { class: 'bootcraft-setting' }, control(style, options, tools, help.id), help)];
      }

      if (shown.has(style.set)) {
        return [];
      }

      shown.add(style.set);
      const set = sets.find(({ name }) => name === style.set);
      const help = h('p', { class: 'bootcraft-help', id: uniqueId() }, set?.description ?? '');

      return [
        h(
          'fieldset',
          { class: 'bootcraft-setting', 'aria-describedby': help.id },
          h('legend', {}, set?.title ?? ''),
          h(
            'div',
            { class: 'bootcraft-sides' },
            ...styles.filter((other) => other.set === style.set).map((other) => control(other, options, tools)),
          ),
          help,
        ),
      ];
    });
  };

  return [
    sizeSelect(options, tools),
    ...groups
      .map(({ name, title }) => ({ name, title, styles: allowed.filter(({ group }) => group === name) }))
      .filter(({ styles }) => styles.length > 0)
      .map(({ name, title, styles }) => {
        const isUsed = styles.some((style) => options.styles?.[style.name] !== undefined);
        const element = h(
          'details',
          {
            class: 'bootcraft-group',
            open: options.openGroups.get(name) ?? false,
            toggle: () => options.openGroups.set(name, element.open),
          },
          h('summary', {}, isUsed ? translate('hasValues', title) : title),
          ...rows(styles),
        );

        return element;
      }),
  ];
}

function sizeSelect({ size, styles = {}, setSize }: StylePanelOptions, { schema, translate }: Tools): HTMLElement {
  const help = h('p', { class: 'bootcraft-help', id: uniqueId() }, translate('styleScreenHelp'));
  const input = h(
    'select',
    { id: uniqueId(), 'aria-describedby': help.id, change: () => setSize(input.value) },
    ...schema.breakpoints.map((breakpoint) => {
      const name =
        breakpoint === BASE ? translate('allScreens') : translate('screenFrom', String(schema.widths[breakpoint]));
      const isUsed = breakpoint !== BASE && Object.values(styles).some((values) => breakpoint in values);

      return h('option', { value: breakpoint }, isUsed ? translate('hasValues', name) : name);
    }),
  );
  input.value = size;

  return h(
    'div',
    { class: 'bootcraft-setting', 'data-setting': 'style-size' },
    h(
      'div',
      { class: 'bootcraft-field' },
      h('label', { class: 'bootcraft-label', for: input.id }, translate('styleScreen')),
      input,
    ),
    help,
  );
}

function control(style: Style, options: StylePanelOptions, tools: Tools, describedBy?: string): HTMLElement {
  const { translate, schema } = tools;
  const { size } = options;
  const { breakpoints, widths } = schema;
  const values = options.styles?.[style.name];
  const own = values?.[size];
  const smaller =
    size === BASE ? undefined : valueAt(values, breakpoints[breakpoints.indexOf(size) - 1] ?? BASE, breakpoints);
  const larger = breakpoints.slice(breakpoints.indexOf(size) + 1).find((name) => values?.[name] !== undefined);
  const nothing = translate(size === BASE ? 'notSet' : 'sameAsSmaller');
  const setting = { ...style, control: '', responsive: false, default: '' } as Setting;
  const change = (value: unknown) => options.onChange(style.name, value === '' ? undefined : (value as StyleValue));
  // In the preview, a larger screen would not show the change.
  const note =
    larger === undefined ? null : h('p', { class: 'bootcraft-help' }, translate('largerValue', String(widths[larger])));

  const field = () => {
    switch (style.type) {
      case 'integer':
        return integer(setting, style.title, own ?? '', change, tools, describedBy, String(smaller ?? ''));
      case 'choice':
        return select(setting, style.title, own, change, describedBy, nothing);
      case 'color':
        return color(style.title, String(own ?? ''), change, tools, describedBy, nameOf(smaller, tools) ?? nothing);
      case 'image': {
        const file = { src: String(own ?? '') };

        return mediaControl(
          'image',
          style.title,
          file,
          ({ src }) => change(src),
          tools,
          false,
          describedBy,
          String(smaller ?? nothing),
        );
      }
      case 'font':
        return font(setting, own, change, tools, nothing, describedBy);
    }
  };

  return h('div', { 'data-setting': `style-${style.name}` }, field(), note);
}

function nameOf(value: StyleValue | undefined, { design }: Tools): string | undefined {
  const entry = design?.colors.find(({ id }) => `${GLOBAL}${id}` === value);

  return entry?.title ?? (value === undefined ? undefined : String(value));
}

function font(
  setting: Setting,
  value: StyleValue | undefined,
  onChange: (value: unknown) => void,
  tools: Tools,
  nothing: string,
  describedBy?: string,
): HTMLElement {
  const { translate, design } = tools;
  const options = (design?.fonts ?? []).map(({ id, title }) => ({ value: `${GLOBAL}${id}`, title }));

  if (value !== undefined && !options.some((option) => option.value === value)) {
    options.push({ value: String(value), title: translate('deletedFont') });
  }

  return h(
    'div',
    {},
    select({ ...setting, options }, setting.title, value, onChange, describedBy, nothing),
    options.length === 0 ? h('p', { class: 'bootcraft-help' }, translate('noFonts')) : null,
  );
}
