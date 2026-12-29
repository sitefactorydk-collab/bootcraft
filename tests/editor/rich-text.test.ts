/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { fromClipboard, RichText } from '../../packages/editor/src/rich-text';
import { elements, php } from './helpers';

const richText = new RichText(elements.schema);

// Browsers and PHP read broken HTML such as <svg><p> differently. The server refuses to save it, so it never gets here.
const TEXTS = [
  '',
  ' \n ',
  'Loose text',
  '<p>A &amp; B &lt;c&gt; "d" \'e\' ø\u00a0f</p>',
  '<p>A<br>B</p>\n<ol start="3"><li>C</li></ol>',
  '<ol start="x"><li>A</li></ol>',
  '<p><a href="/x?a=1&amp;b=2" target="_blank">A</a> <a href="#b" target="_top" rel="opener">B</a></p>',
  '<p><a href="javascript:alert(1)">A</a><a href=" java\nscript:alert(1)">B</a><a href="JaVaScRiPt:x">C</a></p>',
  '<p><a href="data:text/html,x">A</a><a href="vbscript:x">B</a><a href="/ok">C</a><a href="mailto:a@b.dk">D</a></p>',
  '<p onclick="x()" style="color:red" class="a">A<script>alert(1)</script><style>p{}</style></p>',
  '<div><p>A</p><section>B</section></div>',
  '<iframe src="x">A</iframe><p>B</p><img src=x onerror=alert(1)>',
  '<p>A<!-- comment --></p>',
  '<h1>A</h1><h2>B</h2><font color="red">C</font>',
  '<p>A</p></body><p>B</p>',
];

describe('formatted text', () => {
  it('is cleaned as on the server', () => {
    expect(TEXTS.map((text) => richText.clean(text))).toEqual(php('clean', TEXTS));
  });

  it.each([
    ['<b><p>A</p><p>B</p></b>', '<p><b>A</b></p><p><b>B</b></p>'],
    ['<a href="/x"><h2>A</h2>B</a>', '<h2><a href="/x">A</a></h2><a href="/x">B</a>'],
    ['<h2>A<p>B</p>C</h2>', '<h2>A</h2><p>B</p><h2>C</h2>'],
    ['<i><ul><li>A</li></ul></i>', '<ul><li><i>A</i></li></ul>'],
    ['<ul><ul><li>A</li></ul></ul>', '<ul><li><ul><li>A</li></ul></li></ul>'],
    ['<div>A</div><div>B</div><div></div>', '<p>A</p><p>B</p>'],
    ['<li>A</li>', '<p>A</p>'],
    ['A<ul> </ul><blockquote></blockquote><ol><li></li></ol>', 'A<ol><li></li></ol>'],
    ['A<b> </b>B<b></b>', 'A B'],
    ['<b>A<i>B<b>C</b></i></b>', '<b>A<i>BC</i></b>'],
    ['<p></p><p> <br></p>', '<p></p><p><br></p>'],
    ['<pre>\n\n A\n</pre>', '<pre> A\n</pre>'],
  ])('gets one structure: %s', (html, expected) => {
    expect(richText.clean(html)).toBe(expected);
    expect(php('clean', [expected])).toEqual([expected]);
  });

  it('is not bold after copying from Google Docs', () => {
    const html = '<b style="font-weight:normal;" id="docs-internal-guid-1"><p>A</p><p><b>B</b></p></b>';

    expect(richText.clean(fromClipboard(html))).toBe('<p>A</p><p><b>B</b></p>');
  });

  it('stays the same in the editor, on the server and in the browser, whatever it was', () => {
    const texts = randomTexts(3000);
    const typed = texts.map((text) => richText.clean(text));
    const sent = php<string[]>('clean', texts);

    expect(typed.map((text) => richText.clean(text))).toEqual(typed);
    expect(php('clean', typed)).toEqual(typed);
    expect(sent.map((text) => richText.clean(text))).toEqual(sent);
    expect(php('clean', sent)).toEqual(sent);
  });

  it('is empty without visible text', () => {
    expect(['', '<p></p>', '<p>&nbsp;<br></p>', '\u00a0'].map((text) => richText.isEmpty(text))).not.toContain(false);
    expect(richText.isEmpty('<p>.</p>')).toBe(false);
  });
});

/** Broken and unusual HTML, but the same in every run. */
function randomTexts(count: number): string[] {
  const allowed = elements.schema.richText.allowed.map(([tag]) => tag);
  const tags = [...allowed, ...allowed, 'div', 'span', 'script', 'svg', 'table', 'td', 'body', 'form', 'h1', 'dd'];
  const texts = ['a', ' ', '\n', '\t', '&amp;', '<', '>', '&lt;b&gt;', '&nbsp;', 'ø', '😀', '"', "'", '&hellip;'];
  const pieces = [...texts, '<!--x-->', '</p>', '</li>', '</a>', '</b>', '<br>'];
  const attributes: Record<string, string[]> = {
    a: ['', ' href="/x?a=1&b=2"', ' href="java\tscript:x"', ' href="https://a.dk/ü" target=_blank', ' href="/a b"'],
    ol: ['', ' start=3', ' start="3 "'],
  };
  let state = 1;

  const pick = <T>(list: T[]): T => {
    state = (Math.imul(state ^ (state >>> 15), 0x2c1b3c6d) + 0x6d2b79f5) | 0;

    return list[((state ^ (state >>> 13)) >>> 0) % list.length] as T;
  };
  const make = (depth: number): string =>
    Array.from({ length: pick([1, 2, 3]) }, () => {
      if (depth === 0 || pick([true, false, false])) {
        return pick(pieces);
      }

      const tag = pick(tags);
      const start = `<${tag}${pick(attributes[tag] ?? [''])}>`;

      return `${start}${make(depth - 1)}${pick([true, true, true, true, false]) ? `</${tag}>` : ''}`;
    }).join('');

  return Array.from({ length: count }, () => make(5));
}
