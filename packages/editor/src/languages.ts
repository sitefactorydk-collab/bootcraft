/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { LanguageLink } from './host';

/**
 * The list of languages for the preview. It must give the same HTML as LanguageRenderer.php.
 *
 * @param id   For the list below the button.
 * @param name For the button, if the current language is none of these.
 */
export function languageList(
  document: Document,
  languages: LanguageLink[],
  id: string,
  isShort: boolean,
  asButton: boolean,
  name: string,
): Element {
  const make = (tag: string, attributes: Record<string, string>, ...content: (Node | string)[]) => {
    const element = document.createElement(tag);
    Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));
    element.append(...content);

    return element;
  };
  const textOf = ({ title, code }: LanguageLink) =>
    isShort ? [code, make('span', { class: 'visually-hidden' }, ` ${title}`)] : [title];
  const about = ({ tag, isRtl }: LanguageLink) => ({ lang: tag, ...(isRtl ? { dir: 'rtl' } : {}) });

  const items = languages.map((language) =>
    make(
      'li',
      { class: `bootcraft-menu-entry${language.isCurrent ? ' bootcraft-menu-active' : ''}` },
      make(
        'a',
        {
          class: 'bootcraft-menu-link',
          ...(language.url === '' ? {} : { href: language.url }),
          ...about(language),
          hreflang: language.tag,
          ...(language.isCurrent ? { 'aria-current': 'true' } : {}),
        },
        ...textOf(language),
      ),
    ),
  );

  if (!asButton) {
    return make('ul', { class: 'bootcraft-menu-list' }, ...items);
  }

  const current = languages.find(({ isCurrent }) => isCurrent);
  const button = make(
    'button',
    {
      class: 'bootcraft-menu-toggle bootcraft-menu-link',
      type: 'button',
      'aria-expanded': 'false',
      'aria-controls': id,
    },
    current === undefined ? make('span', {}, name) : make('span', about(current), ...textOf(current)),
    make('span', { class: 'bootcraft-menu-arrow', 'aria-hidden': 'true' }),
  );

  return make(
    'ul',
    { class: 'bootcraft-menu-list' },
    make('li', { class: 'bootcraft-menu-entry' }, button, make('ul', { class: 'bootcraft-menu-list', id }, ...items)),
  );
}
