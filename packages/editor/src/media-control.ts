/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import { errorText, labelled, showError } from './controls';
import type { Tools } from './controls';
import { h, uniqueId } from './dom';
import type { MediaKind, TextKey } from './host';
import { embedPage, isSafeMedia, readEmbed } from './media';
import type { MediaFile } from './schema';

const CHOOSE: Record<MediaKind, TextKey> = {
  image: 'chooseImage',
  video: 'chooseVideo',
  captions: 'chooseCaptions',
};

/** How long to wait for an image to tell its size, in ms. */
const MAX_WAIT = 5000;

interface Size {
  width: number;
  height: number;
}

/**
 * The size of an image in pixels.
 *
 * @returns null if it cannot be loaded.
 */
function measure(address: string): Promise<Size | null> {
  return new Promise((resolve) => {
    const image = new Image();
    image.onload = () => resolve({ width: image.naturalWidth, height: image.naturalHeight });
    image.onerror = () => resolve(null);
    setTimeout(() => resolve(null), MAX_WAIT);
    image.src = address;
  });
}

/**
 * A file of the website: chosen from the media manager, or with its address. For an image, onChange gets its size, too.
 *
 * @param sameSite  Whether the file must be on the website itself.
 * @param inherited What applies if there is none, for styles.
 */
export function mediaControl(
  kind: MediaKind,
  label: string,
  value: MediaFile,
  onChange: (value: MediaFile) => void,
  tools: Tools,
  sameSite: boolean,
  describedBy?: string,
  inherited?: string,
): HTMLElement {
  const { translate, schema, media } = tools;
  const isImage = kind === 'image';
  const error = errorText();
  const id = uniqueId();
  const preview = h('img', { class: 'bootcraft-thumbnail', alt: '' });
  const input = h('input', {
    type: 'text',
    inputmode: 'url',
    id: uniqueId(),
    spellcheck: 'false',
    autocomplete: 'off',
    placeholder: inherited,
    'aria-describedby': [describedBy, error.id].filter(Boolean).join(' '),
    input: () => {
      current = input.value.trim();
      isChecked = false;
      // Without a size, because that of the last image would be wrong.
      onChange(isImage ? { src: current, width: 0, height: 0 } : { src: current });
      check();
    },
    // Only now, so that no half typed address is loaded.
    change: () => void finish(media?.shorten(current) ?? current),
  });
  const choose = h('button', { type: 'button', click: () => void pick() }, translate(CHOOSE[kind]));
  const remove = h(
    'button',
    {
      type: 'button',
      click: () => {
        void finish('');
        (media?.choose === undefined ? input : choose).focus();
      },
    },
    translate('removeFile'),
  );
  let current = value.src;
  let isChecked = true;

  const isUsable = () => current !== '' && isSafeMedia(current, schema, sameSite);

  function check(): void {
    const isSafe = isSafeMedia(current, schema, sameSite);
    showError(input, error, isSafe ? '' : translate(sameSite ? 'unsafeFile' : 'unsafeImage'));
    remove.hidden = current === '';
    preview.hidden = !isImage || !isUsable() || !isChecked;

    if (!preview.hidden) {
      preview.src = media?.url(current) ?? current;
    }
  }

  async function finish(address: string): Promise<void> {
    const isSame = address === value.src && isChecked;
    current = address;
    isChecked = true;
    input.value = address;
    check();

    if (isSame) {
      return;
    }

    if (!isImage || !isUsable()) {
      onChange(isImage ? { src: address, width: 0, height: 0 } : { src: address });

      return;
    }

    const size = await measure(media?.url(address) ?? address);

    // The user has typed something else in the meantime.
    if (current !== address) {
      return;
    }

    onChange({ src: address, width: size?.width ?? 0, height: size?.height ?? 0 });

    if (size === null) {
      preview.hidden = true;
      showError(input, error, translate('imageUnknown'));
    }
  }

  async function pick(): Promise<void> {
    try {
      const chosen = await media?.choose?.(kind, `${label}: ${translate(CHOOSE[kind])}`);

      if (chosen !== undefined && chosen !== null) {
        isChecked = false;
        await finish(chosen);
      }
    } catch {
      showError(input, error, translate('cannotChoose'));
    }
  }

  input.value = current;
  check();

  return h(
    'div',
    { class: 'bootcraft-field bootcraft-media', role: 'group', 'aria-labelledby': id },
    h('span', { class: 'bootcraft-label', id }, label),
    preview,
    h('div', { class: 'bootcraft-actions' }, media?.choose === undefined ? null : choose, remove),
    labelled(translate('fileAddress'), input),
    error,
  );
}

/** A video on YouTube or Vimeo. People paste its address, and only the provider and the id are kept. */
export function embedControl(
  label: string,
  value: string,
  onChange: (value: string) => void,
  tools: Tools,
  describedBy?: string,
): HTMLElement {
  const { translate, schema } = tools;
  const error = errorText();
  const input = h('input', {
    type: 'text',
    inputmode: 'url',
    id: uniqueId(),
    spellcheck: 'false',
    autocomplete: 'off',
    placeholder: 'https://www.youtube.com/watch?v=…',
    'aria-describedby': [describedBy, error.id].filter(Boolean).join(' '),
    input: () => {
      const found = readEmbed(input.value, schema);
      showError(input, error, found === null ? translate('invalidVideo') : '');

      if (found !== null) {
        onChange(found);
      }
    },
  });
  input.value = embedPage(value, schema);

  return h('div', {}, labelled(label, input), error);
}
