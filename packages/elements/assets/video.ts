/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

const TITLES: Record<string, string> = { youtube: 'YouTube', vimeo: 'Vimeo' };

/**
 * The address of the player. It is made here from the provider and the id, so a page cannot name any other address.
 */
function player(video: string): string | null {
  const [, provider, id = '', hash] =
    /^(youtube):([\w-]{11})$/.exec(video) ?? /^(vimeo):(\d{6,12})(?::([\da-f]{6,16}))?$/.exec(video) ?? [];

  switch (provider) {
    case 'youtube':
      return `https://www.youtube-nocookie.com/embed/${id}?autoplay=1&rel=0`;
    case 'vimeo':
      return `https://player.vimeo.com/video/${id}?autoplay=1&dnt=1${hash === undefined ? '' : `&h=${hash}`}`;
    default:
      return null;
  }
}

/**
 * Loads a video from YouTube or Vimeo when the visitor asks for it, and nothing before that. The answer counts for this
 * one video and is not stored.
 */
document.addEventListener('click', ({ target }) => {
  const box =
    target instanceof Element && target.closest('button') !== null
      ? target.closest<HTMLElement>('.bootcraft-video-consent')
      : null;
  const video = box?.dataset.video ?? '';
  const address = player(video);

  if (box === null || address === null) {
    return;
  }

  const frame = document.createElement('iframe');
  frame.className = box.className.replace('bootcraft-video-consent', '').trim();
  frame.src = address;
  frame.title = box.dataset.title || (TITLES[video.split(':')[0] ?? ''] ?? '');
  frame.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
  frame.allowFullscreen = true;
  // YouTube refuses to play if it does not learn which website shows the video.
  frame.referrerPolicy = 'strict-origin-when-cross-origin';
  box.replaceWith(frame);
  // The button is gone, and the keyboard must not start at the top of the page again.
  frame.focus();
});

export {};
