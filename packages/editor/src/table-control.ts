/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Tools } from './controls';
import { h, uniqueId } from './dom';
import type { Props, Setting } from './schema';

/**
 * A list of rows, which each hold a list of cells with one text, shown as a table to type in. Cells that are copied
 * from a spreadsheet can be pasted. Setting.php makes sure that the setting has this form.
 */
export function tableControl(
  setting: Setting,
  value: Props[],
  onChange: (value: Props[]) => void,
  tools: Tools,
  help: HTMLElement,
): HTMLElement {
  const { translate } = tools;
  const cellList = setting.item?.settings[0] as Setting;
  const textSetting = cellList.item?.settings[0] as Setting;
  const maxRows = setting.maxItems ?? 0;
  const maxColumns = cellList.maxItems ?? 0;

  let rows = value.map((row) => (row[cellList.name] as Props[]).map((cell) => String(cell[textSetting.name])));
  /** The cell that was used last. The buttons work on its row and column. */
  let at = { row: 0, column: 0 };

  const width = () => Math.max(0, ...rows.map((row) => row.length));
  const body = h('tbody');
  const place = h('p', { class: 'bootcraft-help', id: uniqueId() });
  const nameOf = (row: number, column: number) => translate('cell', String(row + 1), String(column + 1));

  /** Every row gets the same number of cells. An AI app may have made a page with others. */
  const even = () => {
    const columns = width();
    rows = rows.map((row) => [...row, ...Array<string>(columns - row.length).fill('')]);
  };

  const send = () => {
    even();
    onChange(rows.map((row) => ({ [cellList.name]: row.map((text) => ({ [textSetting.name]: text })) })));
  };

  const input = (row: number, column: number) =>
    body.rows[row]?.cells[column]?.querySelector<HTMLInputElement>('input') ?? null;

  const moveTo = (row: number, column: number) => {
    at = {
      row: Math.max(0, Math.min(row, rows.length - 1)),
      column: Math.max(0, Math.min(column, width() - 1)),
    };
    place.textContent = rows.length === 0 ? '' : nameOf(at.row, at.column);
  };

  function draw(): void {
    even();
    body.replaceChildren(
      ...rows.map((row, r) =>
        h(
          'tr',
          {},
          ...row.map((text, c) => {
            const field = h('input', {
              type: 'text',
              maxlength: textSetting.maxLength,
              'aria-label': nameOf(r, c),
              focus: () => moveTo(r, c),
              input: () => {
                (rows[r] as string[])[c] = field.value;
                send();
              },
              keydown: (event: KeyboardEvent) => {
                if (event.key === 'Enter' && !event.isComposing) {
                  event.preventDefault();
                  input(r + (event.shiftKey ? -1 : 1), c)?.focus();
                }
              },
              paste: (event: ClipboardEvent) => paste(event, r, c),
            });
            field.value = text;

            return h('td', {}, field);
          }),
        ),
      ),
    );
    moveTo(at.row, at.column);
    showLimits();
  }

  function paste(event: ClipboardEvent, row: number, column: number): void {
    const copied = readCells(event.clipboardData?.getData('text/plain') ?? '');

    // A single text goes to the cursor, as always.
    if (copied.length < 2 && (copied[0]?.length ?? 0) < 2) {
      return;
    }

    event.preventDefault();
    even();
    const columns = Math.min(maxColumns, Math.max(width(), column + Math.max(...copied.map((cells) => cells.length))));
    const height = Math.min(maxRows, Math.max(rows.length, row + copied.length));
    const max = textSetting.maxLength ?? 0;
    const isCut = columns < column + Math.max(...copied.map((cells) => cells.length)) || height < row + copied.length;

    rows = Array.from({ length: height }, (_, r) =>
      Array.from({ length: columns }, (_, c) => {
        const text = copied[r - row]?.[c - column];

        return text === undefined ? (rows[r]?.[c] ?? '') : [...text].slice(0, max).join('');
      }),
    );
    change(row, column);

    if (isCut) {
      tools.announce(translate('tableFull', String(maxRows), String(maxColumns)));
    }
  }

  /** Draws the table again and puts the cursor into a cell. */
  function change(row: number, column: number): void {
    at = { row, column };
    draw();
    send();
    input(at.row, at.column)?.focus();
  }

  const button = (text: string, click: () => void) => h('button', { type: 'button', click }, text);
  const addRow = button(translate('addRow'), () => {
    if (rows.length < maxRows) {
      const row = rows.length === 0 ? 0 : at.row + 1;
      rows.splice(row, 0, Array<string>(Math.max(1, width())).fill(''));
      change(row, at.column);
    }
  });
  const addColumn = button(translate('addColumn'), () => {
    if (rows.length > 0 && width() < maxColumns) {
      const column = width() === 0 ? 0 : at.column + 1;
      rows.forEach((row) => row.splice(column, 0, ''));
      change(at.row, column);
    }
  });
  const deleteRow = button(translate('deleteRow'), () => {
    if (rows.length > 1) {
      rows.splice(at.row, 1);
      change(at.row, at.column);
    }
  });
  const deleteColumn = button(translate('deleteColumn'), () => {
    if (width() > 1) {
      rows.forEach((row) => row.splice(at.column, 1));
      change(at.row, at.column);
    }
  });
  const moveRow = (by: number) => () => {
    const [from, to] = [at.row, at.row + by];

    if (to >= 0 && to < rows.length) {
      rows.splice(to, 0, ...rows.splice(from, 1));
      change(to, at.column);
    }
  };
  const moveColumn = (by: number) => () => {
    const [from, to] = [at.column, at.column + by];

    if (to >= 0 && to < width()) {
      rows.forEach((row) => row.splice(to, 0, ...row.splice(from, 1)));
      change(at.row, to);
    }
  };

  function showLimits(): void {
    addRow.setAttribute('aria-disabled', String(rows.length >= maxRows));
    addColumn.setAttribute('aria-disabled', String(rows.length === 0 || width() >= maxColumns));
    deleteRow.setAttribute('aria-disabled', String(rows.length < 2));
    deleteColumn.setAttribute('aria-disabled', String(width() < 2));
  }

  draw();

  return h(
    'fieldset',
    { class: 'bootcraft-setting', 'aria-describedby': help.id },
    h('legend', {}, setting.title),
    help,
    h('div', { class: 'bootcraft-table' }, h('table', { role: 'presentation' }, body)),
    place,
    h(
      'div',
      { class: 'bootcraft-actions', role: 'group', 'aria-describedby': place.id },
      addRow,
      addColumn,
      deleteRow,
      deleteColumn,
      button(translate('moveRowUp'), moveRow(-1)),
      button(translate('moveRowDown'), moveRow(1)),
      button(translate('moveColumnBack'), moveColumn(-1)),
      button(translate('moveColumnOn'), moveColumn(1)),
    ),
  );
}

/**
 * Cells as spreadsheets copy them: a tab between cells and a line break between rows. A cell with a line break or a
 * quotation mark is in quotation marks.
 */
export function readCells(text: string): string[][] {
  const rows: string[][] = [];

  if (!text.includes('\t')) {
    // Without a tab, quotation marks can be part of an ordinary text.
    return lines(text).map((line) => [line.trim()]);
  }

  for (const [, quoted, plain = '', end] of text
    .replace(/\r\n?/g, '\n')
    .replace(/\n$/, '')
    .matchAll(/(?:"((?:[^"]|"")*)"(?=[\t\n]|$)|([^\t\n]*))(\t|\n|$)/g)) {
    if (rows.length === 0) {
      rows.push([]);
    }

    rows.at(-1)?.push((quoted?.replaceAll('""', '"') ?? plain).replace(/\s+/g, ' ').trim());

    if (end === '\n') {
      rows.push([]);
    } else if (end === '') {
      break;
    }
  }

  return rows;
}

const lines = (text: string) => text.replace(/\r\n?/g, '\n').replace(/\n$/, '').split('\n');
