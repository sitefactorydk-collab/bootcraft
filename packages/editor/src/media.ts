/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { MediaFile, Schema, Setting } from './schema';

/**
 * Turns a stored address into one that the preview can load. In the window of the editor, images/photo.jpg would be a
 * file of the administration.
 */
export type ResolveMedia = (address: string) => string;

export const asStored: ResolveMedia = (address) => address;

/** Whether the address may be used for an image or, with sameSite, for a file that must be on the website itself. */
export function isSafeMedia(address: string, { media, url }: Schema, sameSite = false): boolean {
  return (
    new TextEncoder().encode(address).length <= url.maxLength &&
    new RegExp(sameSite ? media.sameSite : media.pattern).test(address)
  );
}

/** The address for a setting, or an empty text if there is none that can be used. */
export function mediaAddress(
  file: unknown,
  setting: Setting | undefined,
  schema: Schema,
  resolve: ResolveMedia,
): string {
  const { src } = file as MediaFile;
  const isSafe = isSafeMedia(src, schema, setting?.type === 'file' || setting?.sameSite === true);

  return src === '' || !isSafe ? '' : resolve(src);
}

const CSS_ESCAPES: Record<string, string> = {
  '"': '%22',
  "'": '%27',
  '(': '%28',
  ')': '%29',
  '<': '%3C',
  '>': '%3E',
};

/** The address inside url("…"), as in MediaUrl.php. */
export function cssAddress(address: string): string {
  return address.replace(/["'()<>]/g, (character) => CSS_ESCAPES[character] ?? '');
}

/** The name of the provider of a video, such as "YouTube". */
export function embedProvider(value: string, { embed }: Schema): string {
  return new RegExp(embed.pattern).test(value) ? (embed.providers[value.split(':')[0] ?? ''] ?? '') : '';
}

/** The page of a video on the website of its provider, as in EmbedType.php. */
export function embedPage(value: string, { embed }: Schema): string {
  const [provider, id = '', hash] = new RegExp(embed.pattern).test(value) ? value.split(':') : [];

  switch (provider) {
    case 'youtube':
      return `https://www.youtube.com/watch?v=${id}`;
    case 'vimeo':
      return `https://vimeo.com/${id}${hash === undefined ? '' : `/${hash}`}`;
    default:
      return '';
  }
}

/**
 * Finds the video in what people copy: the address of its page, a short or shared one, or the code for embedding.
 *
 * @returns null if there is none.
 */
export function readEmbed(typed: string, { embed }: Schema): string | null {
  const text = /src=["']([^"']+)["']/.exec(typed)?.[1] ?? typed.trim();

  if (new RegExp(embed.pattern).test(text)) {
    return text;
  }

  let url: URL;

  try {
    url = new URL(/^(https?:)?\/\//i.test(text) ? text.replace(/^\/\//, 'https://') : `https://${text}`);
  } catch {
    return null;
  }

  const host = url.hostname.replace(/^(www|m|music|player)\./, '');
  const parts = url.pathname.split('/').filter((part) => part !== '');
  let found = '';

  if (host === 'youtu.be') {
    found = `youtube:${parts[0] ?? ''}`;
  } else if (host === 'youtube.com' || host === 'youtube-nocookie.com') {
    const isNamed = ['embed', 'shorts', 'live', 'v'].includes(parts[0] ?? '');
    found = `youtube:${isNamed ? (parts[1] ?? '') : (url.searchParams.get('v') ?? '')}`;
  } else if (host === 'vimeo.com') {
    const at = parts.findIndex((part) => /^\d+$/.test(part));
    const hash = url.searchParams.get('h') ?? parts[at + 1];
    found = at < 0 ? '' : `vimeo:${parts[at]}${hash === undefined ? '' : `:${hash}`}`;
  }

  return found !== '' && new RegExp(embed.pattern).test(found) ? found : null;
}
