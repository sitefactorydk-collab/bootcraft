/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

/**
 * Browsers do not run scripts that come from a text, so every script is made again. As on a normal page, each one
 * waits for those before it.
 */
async function run(places: Map<Comment, HTMLScriptElement>): Promise<void> {
  for (const [place, { attributes, text }] of places) {
    const script = document.createElement('script');
    [...attributes].forEach(({ name, value }) => script.setAttribute(name, value));
    script.text = text;

    const isLoaded = new Promise((resolve) => {
      script.addEventListener('load', resolve);
      script.addEventListener('error', resolve);
    });
    place.replaceWith(script);

    if (script.src !== '' && !attributes.getNamedItem('async')) {
      await isLoaded;
    }
  }
}

/**
 * Raw HTML waits as text in an attribute until the visitor agrees. Browsers load nothing of it before that. The answer
 * counts for this one element and is not stored.
 */
document.addEventListener('click', ({ target }) => {
  const box =
    target instanceof Element && target.closest('button') !== null
      ? target.closest<HTMLElement>('.bootcraft-html-consent')
      : null;
  const element = box?.parentElement;

  if (box === null || element == null) {
    return;
  }

  const template = document.createElement('template');
  template.innerHTML = box.dataset.code ?? '';
  const content = document.importNode(template.content, true);
  const places = new Map<Comment, HTMLScriptElement>();

  for (const script of content.querySelectorAll('script')) {
    const place = document.createComment('');
    places.set(place, script);
    script.replaceWith(place);
  }

  box.replaceWith(content);
  // The button is gone, and the keyboard must not start at the top of the page again.
  element.tabIndex = -1;
  element.focus();
  void run(places);
});

export {};
