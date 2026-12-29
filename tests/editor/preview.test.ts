/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Page, PageNode } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import { elements, normalised, openCanvas, php, previewHtml, samplePages } from './helpers';

describe('the preview has the same HTML as the public page', () => {
  it.each(samplePages())('$name', async ({ page, html }) => {
    expect(previewHtml(await openCanvas(page))).toBe(normalised(html));
  });

  it('with every option of every element at every screen size', async () => {
    const nodes = elements.all().flatMap((definition) =>
      definition.settings.flatMap((setting) => {
        const values: unknown[] = {
          choice: (setting.options ?? []).map((option) => option.value),
          integer: [setting.min, setting.max],
          boolean: [true, false],
          text: ['', ' ', 'A & <b> "c" \'d\' ø'],
          richText: [
            '',
            '<p>&nbsp;</p>',
            '<p>A &amp; <a href="/x?a=1&amp;b=2" target="_blank">b</a>\u00a0c</p>\n<ul><li>d</li></ul>',
          ],
          link: ['', '/a?b=1&c=2', 'mailto:a@example.com'].flatMap((url) => [
            { url, newTab: false },
            { url, newTab: true },
          ]),
        }[setting.type];
        const all = setting.responsive
          ? values.flatMap((value) => [
              { base: value },
              Object.fromEntries(elements.schema.breakpoints.map((breakpoint) => [breakpoint, value])),
            ])
          : values;

        // With the other settings filled in, because many elements show nothing without a text.
        return all.flatMap((value) =>
          [
            {},
            { text: 'Text', content: '<p>Text</p>', label: 'Label', title: 'Title', divider: true, style: 'outline' },
          ].map((others) => {
            const known = definition.settings.map(({ name }) => name);
            const props = Object.fromEntries(Object.entries(others).filter(([name]) => known.includes(name)));
            return createNode(definition.type, elements, { ...props, [setting.name]: value });
          }),
        );
      }),
    );
    const pages = nodes.map((node): Page => ({ schemaVersion: 1, root: around(node) }));
    const expected = php<string[]>(
      'render',
      pages.map((page) => JSON.stringify(page)),
    );

    expect(nodes.length).toBeGreaterThan(200);

    // All in one page is much faster than hundreds of canvases.
    const editor = await openCanvas({ schemaVersion: 1, root: pages.flatMap((page) => page.root) });

    expect(previewHtml(editor)).toBe(normalised(expected.join('\n')));
  });
});

/** Puts an element where it is allowed. */
function around(node: PageNode): PageNode[] {
  if (elements.allows(null, node.type)) {
    return [node];
  }

  const parent = elements.allows('section', node.type) ? 'section' : 'row';

  return around(createNode(parent, elements, {}, [node]));
}
