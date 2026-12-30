/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Tools } from '../../packages/editor/src/controls';
import { settingControl } from '../../packages/editor/src/controls';
import { RichText } from '../../packages/editor/src/rich-text';
import type { Setting } from '../../packages/editor/src/schema';
import { readCells } from '../../packages/editor/src/table-control';
import { elements, translate } from './helpers';

const { schema } = elements;
const announce = vi.fn();

function show(type: string, name: string, value: unknown) {
  const setting = elements.get(type)?.settings.find((one) => one.name === name) as Setting;
  const onChange = vi.fn();
  const tools: Tools = { schema, richText: new RichText(schema), translate, announce };
  const element = settingControl(setting, value, onChange, tools);
  document.body.replaceChildren(element);
  const press = (text: string) =>
    ([...element.querySelectorAll('button')].find((item) => item.textContent === text) as HTMLButtonElement).click();

  return { element, press, last: () => onChange.mock.lastCall?.[0] as unknown };
}

beforeEach(() => announce.mockClear());

describe('the table', () => {
  const table = (...rows: string[][]) => rows.map((row) => ({ cells: row.map((text) => ({ text })) }));
  const cell = (row: number, column: number) =>
    document.querySelector(`[aria-label="Row ${row}, column ${column}"]`) as HTMLInputElement;
  const type = (input: HTMLInputElement, text: string) => {
    input.value = text;
    input.dispatchEvent(new Event('input'));
  };
  const paste = (input: HTMLInputElement, text: string) => {
    const event = new Event('paste', { cancelable: true });
    Object.assign(event, { clipboardData: { getData: () => text } });
    input.dispatchEvent(event);

    return event.defaultPrevented;
  };

  it('changes a cell', () => {
    const { last } = show('table', 'rows', table(['a', 'b'], ['c', 'd']));
    type(cell(2, 1), 'new');
    expect(last()).toEqual(table(['a', 'b'], ['new', 'd']));
  });

  it('adds, moves and deletes rows and columns at the cell that was used last', () => {
    const { press, last } = show('table', 'rows', table(['a', 'b'], ['c', 'd']));
    cell(1, 1).focus();
    press('Add row');
    expect(last()).toEqual(table(['a', 'b'], ['', ''], ['c', 'd']));
    expect(document.activeElement).toBe(cell(2, 1));
    press('Move row down');
    expect(last()).toEqual(table(['a', 'b'], ['c', 'd'], ['', '']));
    press('Delete row');
    expect(last()).toEqual(table(['a', 'b'], ['c', 'd']));
    cell(1, 1).focus();
    press('Add column');
    expect(last()).toEqual(table(['a', '', 'b'], ['c', '', 'd']));
    press('Move column on');
    expect(last()).toEqual(table(['a', 'b', ''], ['c', 'd', '']));
    press('Delete column');
    expect(last()).toEqual(table(['a', 'b'], ['c', 'd']));
  });

  it('keeps one row and one column, and starts again from nothing', () => {
    const { press, last } = show('table', 'rows', table(['a']));
    press('Delete row');
    press('Delete column');
    expect(last()).toBeUndefined();

    const empty = show('table', 'rows', []);
    empty.press('Add column');
    expect(empty.last()).toBeUndefined();
    empty.press('Add row');
    expect(empty.last()).toEqual(table(['']));
  });

  it('gives every row the same number of cells', () => {
    const { last } = show('table', 'rows', table(['a', 'b', 'c'], ['d']));
    type(cell(2, 3), 'f');
    expect(last()).toEqual(table(['a', 'b', 'c'], ['d', '', 'f']));
  });

  it('takes cells from a spreadsheet and grows for them', () => {
    const { last } = show('table', 'rows', table(['a', 'b'], ['c', 'd']));
    expect(paste(cell(2, 2), '1\t2\r\n3\t"4 ""x""\ny"\r\n')).toBe(true);
    expect(last()).toEqual(table(['a', 'b', ''], ['c', '1', '2'], ['', '3', '4 "x" y']));
    // A single text goes to the cursor.
    expect(paste(cell(1, 1), 'word')).toBe(false);
  });

  it('says so if not everything fits', () => {
    const { last } = show('table', 'rows', table(['a']));
    paste(cell(1, 1), Array(30).fill('x').join('\t'));
    expect((last() as { cells: unknown[] }[])[0]?.cells).toHaveLength(20);
    expect(announce).toHaveBeenCalledWith('Not everything fits. A table can have 200 rows and 20 columns.');
  });

  it('goes down with Enter', () => {
    show('table', 'rows', table(['a'], ['b']));
    cell(1, 1).focus();
    cell(1, 1).dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', cancelable: true }));
    expect(document.activeElement).toBe(cell(2, 1));
  });

  it('reads what programs copy', () => {
    expect(readCells('a\tb\nc\td')).toEqual([
      ['a', 'b'],
      ['c', 'd'],
    ]);
    expect(readCells('a\t\n\tb\n')).toEqual([
      ['a', ''],
      ['', 'b'],
    ]);
    expect(readCells('one\ntwo "x"')).toEqual([['one'], ['two "x"']]);
    expect(readCells('5" pipe\tb')).toEqual([['5" pipe', 'b']]);
  });
});

describe('the icons', () => {
  const open = (element: HTMLElement) => {
    const details = element.querySelector('details') as HTMLDetailsElement;
    details.open = true;
    details.dispatchEvent(new Event('toggle'));

    return details;
  };

  it('names the current one, and shows the others when it is opened', () => {
    const { element, last } = show('icon', 'icon', 'star');
    expect(element.querySelector('summary')?.textContent).toBe('Star');
    expect(element.querySelectorAll('input')).toHaveLength(0);

    const details = open(element);
    expect(details.querySelector<HTMLInputElement>('input:checked')?.value).toBe('star');
    const phone = details.querySelector('input[value="telephone"]') as HTMLInputElement;
    expect(phone.getAttribute('aria-label')).toBe('Telephone');
    phone.click();
    expect(last()).toBe('telephone');
    expect(element.querySelector('summary')?.textContent).toBe('Telephone');
    (details.querySelector('input[type="radio"][value=""]') as HTMLInputElement).click();
    expect(last()).toBe('');
    expect(element.querySelector('summary')?.textContent).toBe('No icon');
  });

  it('finds them by other words, too', () => {
    const { element } = show('icon', 'icon', '');
    const details = open(element);
    const search = details.querySelector('input[type="search"]') as HTMLInputElement;
    search.value = 'mail';
    search.dispatchEvent(new Event('input'));
    const found = [...details.querySelectorAll<HTMLElement>('label')].filter((label) => !label.hidden);

    expect(found.map((label) => label.title)).toContain('Envelope');
    expect(found.map((label) => label.title)).not.toContain('Star');
    expect(details.querySelector('[role="status"]')?.textContent).toBe(`${found.length} found`);
  });
});
