/**
 * Example FAQ
 * (C) 2026 Sitefactory
 * License GPL-2.0-or-later
 *
 * The search:
 *  - starts with the first character and splits the text into words
 *  - shows a question if ALL words are in the question or its answer
 *  - opens the answer if at least one of the words is in it
 *  - marks what it finds, and hides cards without any
 *  - lets answers open and close on their own. Otherwise, opening one closes the others.
 */
(() => {
  'use strict';

  class Faq {
    constructor(root) {
      this.root = root;
      this.grid = root.querySelector('.examplefaq-grid');
      this.cards = [...root.querySelectorAll('.examplefaq-card')];
      this.items = [...root.querySelectorAll('.examplefaq-item')];
      this.input = root.querySelector('.examplefaq-input');
      this.clearButton = root.querySelector('.examplefaq-clear');
      this.noResults = root.querySelector('.examplefaq-no-results');
      this.hasDeepLinks = root.dataset.deepLinks === 'on';
      this.scrolls = root.dataset.scroll === 'on';
      this.offset = Number(root.dataset.scrollOffset) || 0;
      this.columns = [];
      /** The questions that were open before the search, or null if there is none. */
      this.openBefore = null;

      this.items.forEach((item) => {
        item.querySelector('.examplefaq-toggle').addEventListener('click', () => this.toggle(item));
      });
      this.input?.addEventListener('input', () => this.search(this.input.value));
      this.input?.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && this.input.value !== '') {
          event.preventDefault();
          this.clear();
        } else if (event.key === 'Enter') {
          event.preventDefault();
        }
      });
      this.clearButton?.addEventListener('click', () => {
        this.clear();
        this.input.focus();
      });

      // The number of columns comes from the style sheet, so it changes with the size of the window.
      new ResizeObserver(() => this.arrange()).observe(root);
      this.arrange();

      if (this.hasDeepLinks) {
        addEventListener('hashchange', () => this.openFromAddress('smooth'));
        this.openFromAddress('auto');
      }
    }

    isOpen(item) {
      return item.classList.contains('is-open');
    }

    setOpen(item, open) {
      item.classList.toggle('is-open', open);
      item.querySelector('.examplefaq-toggle').setAttribute('aria-expanded', String(open));
      item.querySelector('.examplefaq-answer').hidden = !open;
    }

    toggle(item) {
      const open = !this.isOpen(item);

      if (this.openBefore === null) {
        this.items.forEach((other) => this.setOpen(other, false));
      }

      this.setOpen(item, open);

      if (open && this.scrolls) {
        this.scrollTo(item, 'smooth');
      }

      if (this.hasDeepLinks && (open || location.hash === `#${item.id}`)) {
        const address = location.pathname + location.search + (open ? `#${item.id}` : '');
        history.replaceState(history.state, '', address);
      }
    }

    scrollTo(item, behavior) {
      const top = item.getBoundingClientRect().top + scrollY - this.offset;
      const isCalm = matchMedia('(prefers-reduced-motion: reduce)').matches;
      scrollTo({ top, behavior: isCalm ? 'auto' : behavior });
    }

    openFromAddress(behavior) {
      let id = location.hash.slice(1);

      try {
        id = decodeURIComponent(id);
      } catch {
        // Not encoded. It is used as it is.
      }

      const item = this.items.find((candidate) => id !== '' && candidate.id === id);

      if (item === undefined) {
        return;
      }

      this.clear();
      this.items.forEach((other) => this.setOpen(other, other === item));
      // After the browser has scrolled there itself.
      setTimeout(() => {
        this.scrollTo(item, behavior);
        item.querySelector('.examplefaq-toggle').focus({ preventScroll: true });
      }, 150);
    }

    /** Puts the cards into columns, each new one into the next column, so that there are no gaps between them. */
    arrange() {
      const count = Number(getComputedStyle(this.grid).getPropertyValue('--examplefaq-count')) || 1;
      const focused = document.activeElement;

      if (count !== this.columns.length) {
        this.columns = Array.from({ length: count }, () => {
          const column = document.createElement('div');
          column.className = 'examplefaq-column';

          return column;
        });
        this.grid.replaceChildren(...this.columns);
        this.grid.classList.add('is-arranged');
      }

      const places = this.columns.map(() => []);
      const visible = this.cards.filter((card) => !card.hidden);
      visible.forEach((card, i) => places[i % count].push(card));
      places[count - 1].push(...this.cards.filter((card) => card.hidden));

      this.columns.forEach((column, i) => {
        // Moving a card takes the focus away and stops its animations, so it only happens if needed.
        if (places[i].length !== column.children.length || places[i].some((card, n) => card !== column.children[n])) {
          column.replaceChildren(...places[i]);
        }
      });

      if (focused !== document.activeElement && this.root.contains(focused)) {
        focused.focus({ preventScroll: true });
      }
    }

    search(text) {
      const words = [
        ...new Set(
          text
            .toLowerCase()
            .split(/\s+/)
            .filter((word) => word !== ''),
        ),
      ];

      this.unmark();

      if (words.length === 0) {
        this.reset();

        return;
      }

      this.openBefore ??= this.items.filter((item) => this.isOpen(item));
      this.clearButton.hidden = false;

      for (const item of this.items) {
        const question = item.querySelector('.examplefaq-text').textContent.toLowerCase();
        const answer = item.querySelector('.examplefaq-content').textContent.toLowerCase();
        const isFound = words.every((word) => question.includes(word) || answer.includes(word));

        item.hidden = !isFound;
        this.setOpen(item, isFound && words.some((word) => answer.includes(word)));

        if (isFound) {
          this.mark(item, words);
        }
      }

      this.cards.forEach((card) => {
        card.hidden = card.querySelector('.examplefaq-item:not([hidden])') === null;
      });

      if (this.noResults) {
        this.noResults.hidden = this.cards.some((card) => !card.hidden);
      }

      this.arrange();
    }

    clear() {
      if (this.input) {
        this.input.value = '';
      }

      this.unmark();
      this.reset();
    }

    reset() {
      if (this.openBefore === null) {
        return;
      }

      [...this.cards, ...this.items].forEach((element) => {
        element.hidden = false;
      });
      this.items.forEach((item) => this.setOpen(item, this.openBefore.includes(item)));
      this.openBefore = null;
      this.clearButton.hidden = true;

      if (this.noResults) {
        this.noResults.hidden = true;
      }

      this.arrange();
    }

    mark(item, words) {
      // The longest first, so that "booking" is not found as "book" and "ing".
      const pattern = [...words]
        .sort((a, b) => b.length - a.length)
        .map((word) => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'))
        .join('|');

      for (const target of item.querySelectorAll('.examplefaq-text, .examplefaq-content')) {
        const walker = document.createTreeWalker(target, NodeFilter.SHOW_TEXT);
        const texts = [];

        while (walker.nextNode()) {
          texts.push(walker.currentNode);
        }

        for (const text of texts) {
          // With a group, split() also returns what it found, at every second place.
          const parts = text.data.split(new RegExp(`(${pattern})`, 'gi'));

          if (parts.length > 1) {
            text.replaceWith(
              ...parts.map((part, i) => {
                if (i % 2 === 0) {
                  return part;
                }

                const mark = document.createElement('mark');
                mark.className = 'examplefaq-mark';
                mark.textContent = part;

                return mark;
              }),
            );
          }
        }
      }
    }

    unmark() {
      for (const mark of this.root.querySelectorAll('.examplefaq-mark')) {
        const parent = mark.parentNode;
        mark.replaceWith(mark.textContent);
        parent.normalize();
      }
    }
  }

  // Joomla loads this file with "defer", so the whole page is there.
  document.querySelectorAll('.examplefaq').forEach((root) => new Faq(root));
})();
