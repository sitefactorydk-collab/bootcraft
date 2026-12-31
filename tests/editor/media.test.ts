/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { MediaOptions } from '../../joomla/editor/media';
import { mediaLibrary } from '../../joomla/editor/media';
import type { Tools } from '../../packages/editor/src/controls';
import { settingControl } from '../../packages/editor/src/controls';
import type { MediaLibrary } from '../../packages/editor/src/index';
import { embedPage, isSafeMedia, readEmbed } from '../../packages/editor/src/media';
import { RichText } from '../../packages/editor/src/rich-text';
import type { Setting } from '../../packages/editor/src/schema';
import { elements, translate } from './helpers';

const { schema } = elements;
const settingOf = (type: string, name: string) =>
  elements.get(type)?.settings.find((setting) => setting.name === name) as Setting;

/** jsdom loads no images, so this decides what the browser would find. */
class FakeImage {
  static known: Record<string, [number, number]> = {};
  naturalWidth = 0;
  naturalHeight = 0;
  onload = () => {};
  onerror = () => {};

  set src(address: string) {
    const size = FakeImage.known[address];
    [this.naturalWidth, this.naturalHeight] = size ?? [0, 0];
    queueMicrotask(() => (size === undefined ? this.onerror() : this.onload()));
  }
}

beforeEach(() => {
  vi.stubGlobal('Image', FakeImage);
  document.body.replaceChildren();
});

afterEach(() => {
  vi.unstubAllGlobals();
});

function show(setting: Setting, value: unknown, media?: MediaLibrary) {
  const onChange = vi.fn();
  const tools: Tools = { schema, richText: new RichText(schema), translate, announce: () => {}, media };
  const element = settingControl(setting, value, onChange, tools);
  document.body.replaceChildren(element);
  const button = (text: string) =>
    [...element.querySelectorAll('button')].find((item) => item.textContent === text) as HTMLButtonElement;
  const input = element.querySelector('input') as HTMLInputElement;
  const type = (text: string) => {
    input.value = text;
    input.dispatchEvent(new Event('input'));
    input.dispatchEvent(new Event('change'));
  };

  return { element, onChange, button, input, type, error: element.querySelector('.bootcraft-error') as HTMLElement };
}

describe('the control of an image', () => {
  const image = settingOf('image', 'image');
  const empty = { src: '', width: 0, height: 0 };
  const site = (choose: MediaLibrary['choose']): MediaLibrary => ({
    url: (address) => new URL(address, 'https://site.test/').href,
    shorten: (address) => address.replace('https://site.test/', ''),
    ...(choose === undefined ? {} : { choose }),
  });

  it('stores what was chosen in one step, with its size', async () => {
    FakeImage.known = { 'https://site.test/images/a.jpg': [600, 400] };
    const choose = vi.fn(async () => 'images/a.jpg');
    const { onChange, button, input, element } = show(image, empty, site(choose));
    button('Choose image').click();

    await vi.waitFor(() => expect(onChange).toHaveBeenCalled());
    expect(choose).toHaveBeenCalledWith('image', 'Image: Choose image');
    expect(onChange.mock.calls).toEqual([[{ src: 'images/a.jpg', width: 600, height: 400 }]]);
    expect(input.value).toBe('images/a.jpg');
    expect(element.querySelector('img')?.src).toBe('https://site.test/images/a.jpg');
  });

  it('changes nothing if the user cancels, and says if it does not work', async () => {
    const cancelled = show(
      image,
      empty,
      site(async () => null),
    );
    cancelled.button('Choose image').click();
    await Promise.resolve();
    expect(cancelled.onChange).not.toHaveBeenCalled();

    const failed = show(
      image,
      empty,
      site(async () => Promise.reject(new Error('x'))),
    );
    failed.button('Choose image').click();
    await vi.waitFor(() => expect(failed.error.textContent).toContain('media manager'));
    expect(failed.onChange).not.toHaveBeenCalled();
  });

  it('works without a media manager', async () => {
    FakeImage.known = { 'images/b.png': [10, 20] };
    const { onChange, button, type } = show(image, empty);
    expect(button('Choose image')).toBeUndefined();
    type('images/b.png');

    await vi.waitFor(() => expect(onChange).toHaveBeenLastCalledWith({ src: 'images/b.png', width: 10, height: 20 }));
  });

  it('shortens addresses of the website, and tells about files that do not exist', async () => {
    const { onChange, input, type, error } = show(image, empty, site(undefined));
    type('https://site.test/images/none.jpg');

    await vi.waitFor(() => expect(error.hidden).toBe(false));
    expect(error.textContent).toContain('cannot be loaded');
    expect(input.value).toBe('images/none.jpg');
    expect(onChange).toHaveBeenLastCalledWith({ src: 'images/none.jpg', width: 0, height: 0 });
  });

  it('marks what the server would refuse, and does not load it', () => {
    const { element, type, error } = show(image, empty);
    type('javascript:alert(1)');
    expect(error.hidden).toBe(false);
    expect(element.querySelector<HTMLElement>('img')?.hidden).toBe(true);

    const poster = show(settingOf('video', 'poster'), empty);
    poster.type('https://example.com/a.jpg');
    expect(poster.error.textContent).toContain('on this site');
  });

  it('can be emptied', () => {
    const { onChange, button } = show(image, { src: 'images/a.jpg', width: 6, height: 4 });
    button('Remove').click();
    expect(onChange).toHaveBeenLastCalledWith(empty);
    expect(button('Remove').hidden).toBe(true);
  });

  it('a video file has no size', async () => {
    const { onChange, button } = show(
      settingOf('video', 'file'),
      { src: '' },
      site(async () => 'images/a.mp4'),
    );
    button('Choose video').click();
    await vi.waitFor(() => expect(onChange).toHaveBeenLastCalledWith({ src: 'images/a.mp4' }));
  });
});

describe('videos on YouTube and Vimeo', () => {
  it.each([
    ['https://www.youtube.com/watch?v=M7lc1UVf-VE', 'youtube:M7lc1UVf-VE'],
    ['https://www.youtube.com/watch?list=PL1&v=M7lc1UVf-VE&t=10s', 'youtube:M7lc1UVf-VE'],
    ['youtu.be/M7lc1UVf-VE?si=abc', 'youtube:M7lc1UVf-VE'],
    ['https://m.youtube.com/shorts/M7lc1UVf-VE', 'youtube:M7lc1UVf-VE'],
    ['<iframe width="560" src="https://www.youtube-nocookie.com/embed/M7lc1UVf-VE"></iframe>', 'youtube:M7lc1UVf-VE'],
    ['https://vimeo.com/76979871', 'vimeo:76979871'],
    ['https://vimeo.com/76979871/abcdef1234', 'vimeo:76979871:abcdef1234'],
    ['https://player.vimeo.com/video/76979871?h=abcdef1234', 'vimeo:76979871:abcdef1234'],
    ['https://vimeo.com/channels/staffpicks/76979871', 'vimeo:76979871'],
    ['', ''],
    ['https://youtube.com.example.com/watch?v=M7lc1UVf-VE', null],
    ['https://example.com/?u=youtube.com/watch?v=M7lc1UVf-VE', null],
    ['https://www.youtube.com/@channel', null],
    ['javascript:alert(1)', null],
  ])('%s', (typed, expected) => {
    expect(readEmbed(typed, schema)).toBe(expected);
  });

  it('are shown with their address and stored without it', () => {
    const { input, onChange, type, error } = show(settingOf('video', 'embed'), 'vimeo:76979871:abcdef1234');
    expect(input.value).toBe('https://vimeo.com/76979871/abcdef1234');

    type('https://example.com/');
    expect(error.hidden).toBe(false);
    expect(onChange).not.toHaveBeenCalled();

    type('https://youtu.be/M7lc1UVf-VE');
    expect(error.hidden).toBe(true);
    expect(onChange).toHaveBeenLastCalledWith('youtube:M7lc1UVf-VE');
    expect(embedPage('youtube:nope', schema)).toBe('');
  });
});

it('files that load by themselves must be on the website', () => {
  expect(isSafeMedia('https://example.com/a.jpg', schema)).toBe(true);
  expect(['https://example.com/a', '//example.com/a', 'HTTP:a'].map((src) => isSafeMedia(src, schema, true))).toEqual([
    false,
    false,
    false,
  ]);
  expect(['images/a.mp4', '/images/a.mp4', ''].every((src) => isSafeMedia(src, schema, true))).toBe(true);
});

describe("Joomla's media manager", () => {
  const options: MediaOptions = {
    root: 'https://site.test/sub/',
    managerUrl: '/administrator/index.php?option=com_media&view=media&tmpl=component',
    filesUrl: '/administrator/index.php?option=com_media&format=json&task=api.files&url=1',
  };
  const dialog = () => document.querySelector('dialog') as HTMLDialogElement;
  const select = (detail: object) => document.dispatchEvent(new CustomEvent('onMediaFileSelected', { detail }));
  const press = (text: string) =>
    [...dialog().querySelectorAll('button')].find((item) => item.textContent === text)?.click();

  it('gives the address of the file below the website', async () => {
    const fetched = vi.fn<(url: URL) => Promise<unknown>>(async () => ({
      json: async () => ({ success: true, data: [{ url: 'https://site.test/sub/images/caf%C3%A9%201.jpg' }] }),
    }));
    vi.stubGlobal('fetch', fetched);
    const chosen = mediaLibrary(options, translate, () => 'abc').choose?.('image', 'Image');
    const frame = dialog().querySelector('iframe') as HTMLIFrameElement;
    expect(frame.src).toContain('mediatypes=0');

    press('Use this file');
    expect(dialog()).not.toBeNull();
    select({ type: 'dir', path: 'local-images:/x' });
    press('Use this file');
    expect(dialog()).not.toBeNull();

    select({ type: 'file', path: 'local-images:/café 1.jpg' });
    press('Use this file');
    expect(await chosen).toBe('images/caf%C3%A9%201.jpg');
    const [[url]] = fetched.mock.calls as [[URL]];
    expect(url.searchParams.get('path')).toBe('local-images:/café 1.jpg');
    expect(url.searchParams.get('abc')).toBe('1');
    expect(dialog()).toBeNull();
  });

  it('gives nothing if the user cancels or has unselected the file', async () => {
    const chosen = mediaLibrary(options, translate, () => 'abc').choose?.('video', 'Video');
    select({ type: 'file', path: 'local-images:/a.mp4' });
    select({});
    press('Use this file');
    press('Cancel');
    expect(await chosen).toBeNull();
  });

  it('fails if it does not answer', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => ({ json: async () => ({ success: false, data: null }) })),
    );
    const chosen = mediaLibrary(options, translate, () => 'abc').choose?.('image', 'Image');
    select({ type: 'file', path: 'local-images:/a.jpg' });
    press('Use this file');
    await expect(chosen).rejects.toThrow('does not know');
  });

  it('is not offered to users who may not open it', () => {
    const library = mediaLibrary({ ...options, managerUrl: null }, translate, () => 'abc');
    expect(library.choose).toBeUndefined();
    expect(library.url('images/a.jpg')).toBe('https://site.test/sub/images/a.jpg');
    expect(library.shorten('images/a.jpg#joomlaImage://local-images/a.jpg?width=1&height=1')).toBe('images/a.jpg');
  });
});
