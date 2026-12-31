/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { MediaKind, MediaLibrary, Translate } from '../../packages/editor/src/index';

export interface MediaOptions {
  /** The address of the website, with a slash at the end. */
  root: string;
  /** Joomla's media manager without anything around it, or null if the user may not open it. */
  managerUrl: string | null;
  /** Answers with the address of one file. */
  filesUrl: string;
}

/** The numbers that Joomla gives to kinds of files. It counts captions as documents. */
const TYPES: Record<MediaKind, string> = { image: '0', video: '2', captions: '3' };

/** What the media manager tells about a file or folder. */
interface Selected {
  type?: string;
  path?: string;
}

interface Files {
  success: boolean;
  data: { url?: string }[] | null;
}

export function mediaLibrary(options: MediaOptions, translate: Translate, token: () => string): MediaLibrary {
  const { root, managerUrl, filesUrl } = options;

  const shorten = (address: string): string => {
    // People also copy the value of Joomla's own media fields, which has a second address after the #.
    const [plain = ''] = address.split('#joomlaImage:');

    return plain.startsWith(root) ? plain.slice(root.length) : plain;
  };

  async function addressOf(path: string, kind: MediaKind): Promise<string> {
    const url = new URL(filesUrl, location.href);
    url.searchParams.set('path', path);
    url.searchParams.set('mediatypes', TYPES[kind]);
    url.searchParams.set(token(), '1');

    const { success, data }: Files = await (await fetch(url)).json();
    const address = data?.[0]?.url;

    if (!success || address === undefined) {
      throw new Error(`The media manager does not know the address of ${path}`);
    }

    return shorten(new URL(address, root).href);
  }

  return {
    url: (address) => {
      try {
        return new URL(address, root).href;
      } catch {
        return address;
      }
    },
    shorten,
    ...(managerUrl === null
      ? {}
      : {
          choose: async (kind: MediaKind, title: string) => {
            const url = new URL(managerUrl, location.href);
            url.searchParams.set('mediatypes', TYPES[kind]);
            const path = await selectFile(url.href, title, translate);

            return path === null ? null : addressOf(path, kind);
          },
        }),
  };
}

/**
 * Opens Joomla's media manager in a dialog. It reports every click on a file to the window around it.
 *
 * @returns The path of the file, such as "local-images:/photo.jpg", or null if the user has not chosen one.
 */
function selectFile(url: string, title: string, translate: Translate): Promise<string | null> {
  return new Promise((resolve) => {
    let path: string | null = null;
    let answer: string | null = null;

    const dialog = document.createElement('dialog');
    const heading = document.createElement('h2');
    const frame = document.createElement('iframe');
    const actions = document.createElement('div');
    const button = (text: string, click: () => void) => {
      const element = document.createElement('button');
      element.type = 'button';
      element.textContent = text;
      element.addEventListener('click', click);

      return element;
    };
    const select = button(translate('useFile'), () => {
      if (path !== null) {
        answer = path;
        dialog.close();
      }
    });

    const onSelect = (event: Event) => {
      const selected = (event as CustomEvent<Selected>).detail;
      path = selected.type === 'file' && selected.path !== undefined && selected.path !== '' ? selected.path : null;
      select.setAttribute('aria-disabled', String(path === null));
    };

    heading.id = 'bootcraft-media-title';
    heading.textContent = title;
    frame.src = url;
    frame.title = title;
    select.className = 'bootcraft-primary';
    select.setAttribute('aria-disabled', 'true');
    actions.className = 'bootcraft-actions';
    actions.append(
      select,
      button(translate('cancel'), () => dialog.close()),
    );
    dialog.className = 'bootcraft-dialog bootcraft-files';
    dialog.setAttribute('aria-labelledby', heading.id);
    dialog.append(heading, frame, actions);
    dialog.addEventListener('close', () => {
      document.removeEventListener('onMediaFileSelected', onSelect);
      dialog.remove();
      resolve(answer);
    });

    document.addEventListener('onMediaFileSelected', onSelect);
    (document.querySelector('.bootcraft') ?? document.body).append(dialog);
    dialog.showModal();
  });
}
