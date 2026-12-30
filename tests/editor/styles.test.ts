/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Page, PageNode } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import type { Style, Styles, StyleValue } from '../../packages/editor/src/schema';
import { breakpointFor, pageCss, valueAt, withStyle } from '../../packages/editor/src/styles';
import { elements, openCanvas, php, previewHtml, samplePages } from './helpers';

const { schema } = elements;
const { all } = schema.styles;

function valuesOf({ type, min, max, options }: Style): StyleValue[] {
  switch (type) {
    case 'integer':
      return [min as number, (min as number) + 1, max as number];
    case 'choice':
      return (options ?? []).map(({ value }) => value);
    case 'color':
      return ['#0b6b61', 'global:brand'];
    case 'font':
      return ['global:a-1'];
    case 'image':
      return ['images/a.jpg', `https://example.com/it's(1)"</style>.jpg?a=$&&b=1`];
  }
}

const styled = (type: string, styles: Styles, children: PageNode[] = []): PageNode => ({
  ...createNode(type, elements, type === 'heading' ? { text: 'Text' } : {}, children),
  styles,
});

describe('styles', () => {
  it.each(samplePages())('are the same CSS as on the public page: $name', ({ page, css }) => {
    expect(pageCss(page, elements)).toBe(css);
  });

  it('are the same with every value of every style at every screen size, alone and together', async () => {
    const sections = all
      .flatMap((style) =>
        valuesOf(style).flatMap((value) => [
          ...schema.breakpoints.map((size) => ({ [style.name]: { [size]: value } })),
          { [style.name]: Object.fromEntries(schema.breakpoints.map((size) => [size, value])) },
        ]),
      )
      .map((styles) => styled('section', styles));
    const together = schema.breakpoints.map((size) =>
      styled(
        'section',
        Object.fromEntries(all.map((style) => [style.name, { [size]: valuesOf(style).at(-1) }])) as Styles,
      ),
    );
    const page: Page = { schemaVersion: schema.schemaVersion, root: [...sections, ...together] };
    const [expected] = php<string[]>('css', [JSON.stringify(page)]);

    expect(page.root.length).toBeGreaterThan(300);
    expect(expected).toContain('@media (min-width:768px) and (max-width:991.98px)');
    expect(pageCss(page, elements)).toBe(expected);
  });

  it('go to the same tags as on the public page', async () => {
    const both: Styles = { paddingTop: { base: 5 }, visibility: { md: 'hidden' } };
    const row = styled('row', { marginBottom: { base: 1 } }, [styled('column', both, [styled('heading', both)])]);
    const page = { schemaVersion: 2, root: [styled('section', { visibility: { base: 'hidden' } }, [row])] };
    const [html] = php<string[]>('render', [JSON.stringify(page)]);

    expect(previewHtml(await openCanvas(page))).toBe(html);
  });

  it('are changed one value at a time, and stay in order', () => {
    const one = withStyle(undefined, 'textColor', 'md', '#112233', schema);
    const two = withStyle(one, 'paddingTop', 'lg', 0, schema);
    const three = withStyle(two, 'paddingTop', 'base', 8, schema);

    expect(JSON.stringify(three)).toBe('{"paddingTop":{"base":8,"lg":0},"textColor":{"md":"#112233"}}');
    expect(withStyle(one, 'textColor', 'md', undefined, schema)).toBeUndefined();
    expect(one).toEqual({ textColor: { md: '#112233' } });
  });

  it('apply from their screen size upwards', () => {
    const values = { sm: 1, lg: 2 };

    expect(schema.breakpoints.map((size) => valueAt(values, size, schema.breakpoints))).toEqual([
      undefined,
      1,
      1,
      2,
      2,
      2,
    ]);
    expect([375, 575, 576, 768, 1280, 2000].map((width) => breakpointFor(width, schema))).toEqual([
      'base',
      'base',
      'sm',
      'md',
      'xl',
      'xxl',
    ]);
  });
});
