/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { RichText } from '../../packages/editor/src/rich-text';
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

  it('is empty without visible text', () => {
    expect(['', '<p></p>', '<p>&nbsp;<br></p>', '\u00a0'].map((text) => richText.isEmpty(text))).not.toContain(false);
    expect(richText.isEmpty('<p>.</p>')).toBe(false);
  });
});
