/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { Page, PageNode } from '../../packages/editor/src/page';
import { createNode } from '../../packages/editor/src/page';
import type { Setting } from '../../packages/editor/src/schema';
import { elements, normalised, openCanvas, php, previewHtml, samplePages } from './helpers';

describe('the preview has the same HTML as the public page', () => {
  it.each(samplePages())('$name', async ({ page, html }) => {
    expect(previewHtml(await openCanvas(page))).toBe(normalised(html));
  });

  it('with every option of every element at every screen size', async () => {
    const nodes = elements.all().flatMap((definition) =>
      definition.settings.flatMap((setting) => {
        const values = valuesOf(setting);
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
            {
              text: 'Text',
              icon: 'star',
              author: 'Author',
              buttonLabel: 'Go',
              buttons: ['solid', 'outline'].map((style) => ({
                label: 'One',
                link: { url: '/a', newTab: false },
                color: 'dark',
                style,
              })),
              rows: ['a', 'b', 'c'].map((name) => ({ cells: [1, 2].map((n) => ({ text: name + n })) })),
              code: '<i>Code</i>',
              content: '<p>Text</p>',
              label: 'Label',
              menu: 'mainmenu',
              name: 'Name',
              number: '1,250+',
              title: 'Title',
              divider: true,
              style: 'outline',
              image: { src: 'images/a.jpg', width: 6, height: 4 },
              images: [{ image: { src: 'images/a.jpg', width: 0, height: 0 }, alt: 'Alt', caption: 'Caption' }],
              file: { src: 'images/a.mp4' },
              embed: 'youtube:M7lc1UVf-VE',
            },
            {
              askFirst: false,
              code: '<i>Code</i>',
              source: 'external',
              embed: 'vimeo:76979871',
              file: { src: 'images/a.mp4' },
            },
          ].map((others) => {
            const known = definition.settings.map(({ name }) => name);
            const all = { ...others, ...OTHERS[definition.type] };
            const props = Object.fromEntries(Object.entries(all).filter(([name]) => known.includes(name)));
            return createNode(definition.type, elements, { ...props, [setting.name]: value });
          }),
        );
      }),
    );
    const pages = nodes.map((node): Page => ({ schemaVersion: 2, root: around(node) }));
    const expected = php<string[]>(
      'render',
      pages.map((page) => JSON.stringify(page)),
    );

    expect(nodes.length).toBeGreaterThan(200);

    // All in one page is much faster than hundreds of canvases.
    const editor = await openCanvas({ schemaVersion: 2, root: pages.flatMap((page) => page.root) });

    expect(previewHtml(editor)).toBe(normalised(expected.join('\n')));
  });
});

/** Names that mean something else in these elements. */
const OTHERS: Record<string, Record<string, unknown>> = {
  quote: { text: '<p>Text</p>' },
  alert: { text: '<p>Text</p>' },
  card: { text: '<p>Text</p>' },
  list: { items: [{ text: 'One', link: { url: '', newTab: false } }] },
};

/** Values that show every way in which a setting can change the page. */
function valuesOf(setting: Setting): unknown[] {
  switch (setting.type) {
    case 'choice':
      return (setting.options ?? []).map((option) => option.value);
    case 'integer':
      return [setting.min, setting.max];
    case 'boolean':
      return [true, false];
    case 'text':
      return ['', ' ', 'A & <b> "c" \'d\' ø', 'an-id_1'];
    case 'richText':
      return [
        '',
        '<p>&nbsp;</p>',
        '<p>A &amp; <a href="/x?a=1&amp;b=2" target="_blank">b</a>\u00a0c</p>\n<ul><li>d</li></ul>',
      ];
    case 'html':
      return ['', ' ', '<p class="a">A &amp; b</p>\n<script>x("<\/p>")</script><b onclick="c()">c</b>'];
    case 'link':
      return ['', '/a?b=1&c=2', 'mailto:a@example.com'].flatMap((url) => [
        { url, newTab: false },
        { url, newTab: true },
      ]);
    case 'color':
      return ['', '#0b6b61'];
    case 'image':
      return [
        { src: '', width: 0, height: 0 },
        { src: '/a.jpg?b=1&c="d"', width: 0, height: 0 },
        { src: 'images/a.jpg', width: 600, height: 400 },
      ];
    case 'file':
      return [{ src: '' }, { src: 'images/a' }];
    case 'icon':
      return ['', 'star', 'telephone-fill'];
    case 'field':
      return ['', 'opening-hours', 'empty', 'deleted'];
    case 'menu':
      return ['', 'mainmenu', 'empty', 'deleted'];
    case 'embed':
      return ['', 'youtube:M7lc1UVf-VE', 'vimeo:76979871:abcdef1234'];
    case 'list': {
      // One entry for every value of each of its settings, with the others filled in.
      const settings = setting.item?.settings ?? [];
      const full = Object.fromEntries(settings.map((item) => [item.name, valuesOf(item).at(-1)]));
      const entries = settings.flatMap((item) => valuesOf(item).map((value) => ({ ...full, [item.name]: value })));

      return [[], ...entries.map((entry) => [entry]), entries.slice(0, setting.maxItems)];
    }
  }
}

/** Puts an element where it is allowed. */
function around(node: PageNode): PageNode[] {
  if (elements.allows(null, node.type)) {
    return [node];
  }

  return around(createNode(elements.parentFor(node.type), elements, {}, [node]));
}
