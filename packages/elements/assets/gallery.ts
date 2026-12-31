/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/**
 * Shows the images of a gallery large. Without this script, a click opens the file of the image instead.
 */
function open(gallery: HTMLElement, links: HTMLAnchorElement[], start: number): void {
  const button = (name: string, label: string | undefined, sign: string, click: () => void) => {
    const element = document.createElement('button');
    element.type = 'button';
    element.className = `bootcraft-lightbox-${name}`;
    element.setAttribute('aria-label', label ?? '');
    element.textContent = sign;
    element.addEventListener('click', click);

    return element;
  };

  const { close, previous, next } = gallery.dataset;
  const dialog = document.createElement('dialog');
  const position = document.createElement('p');
  const figure = document.createElement('figure');
  let at = start;

  const show = (index: number) => {
    // After the last image comes the first one.
    at = (index + links.length) % links.length;
    const link = links[at] as HTMLAnchorElement;
    const image = document.createElement('img');
    const caption = document.createElement('figcaption');
    image.src = link.href;
    image.alt = link.querySelector('img')?.alt ?? '';
    caption.textContent = link.parentElement?.querySelector('figcaption')?.textContent ?? '';
    // A new image each time. Otherwise, the one before would stay until the next one is loaded.
    figure.replaceChildren(image, ...(caption.textContent === '' ? [] : [caption]));
    position.textContent = links.length > 1 ? `${at + 1} / ${links.length}` : '';
    dialog.setAttribute('aria-label', image.alt || caption.textContent || (close ?? ''));
  };

  dialog.className = 'bootcraft-lightbox';
  // Screen readers say the new image, too, not only its number.
  figure.setAttribute('aria-live', 'polite');
  dialog.append(
    position,
    button('close', close, '×', () => dialog.close()),
    ...(links.length > 1 ? [button('previous', previous, '‹', () => show(at - 1))] : []),
    figure,
    ...(links.length > 1 ? [button('next', next, '›', () => show(at + 1))] : []),
  );
  dialog.addEventListener('keydown', ({ key }) => {
    const forwards = getComputedStyle(dialog).direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight';

    if (key === 'ArrowLeft' || key === 'ArrowRight') {
      show(key === forwards ? at + 1 : at - 1);
    }
  });
  // Beside the image.
  dialog.addEventListener('click', ({ target }) => target === dialog && dialog.close());
  // Closing it, also with Escape, gives the focus back to the link.
  dialog.addEventListener('close', () => {
    dialog.remove();
    document.documentElement.style.overflow = overflow;
  });

  const { overflow } = document.documentElement.style;
  document.documentElement.style.overflow = 'hidden';
  show(start);
  document.body.append(dialog);
  dialog.showModal();
}

document.addEventListener('click', (event) => {
  const link = event.target instanceof Element ? event.target.closest<HTMLAnchorElement>('.bootcraft-gallery a[href]') : null;
  const gallery = link?.closest<HTMLElement>('.bootcraft-gallery');

  // With a key, people want a new tab or window.
  if (!link || !gallery || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
    return;
  }

  event.preventDefault();
  const links = [...gallery.querySelectorAll<HTMLAnchorElement>('a[href]')];
  open(gallery, links, links.indexOf(link));
});

export {};
