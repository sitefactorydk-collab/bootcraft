/**
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

import type { Page } from './page';
import { isSamePage } from './page';

/** Changes of the same thing within this time, such as typing a word, are one step. */
const PAUSE = 1000;
const MAX_STEPS = 100;

/**
 * The states of the page that the user can go back to. It holds pages in our own format. They share everything that did
 * not change, so a step needs little memory.
 */
export class History {
  private past: Page[] = [];
  private future: Page[] = [];
  private lastKey: string | null = null;
  private lastTime = 0;

  constructor(private present: Page) {}

  get canUndo(): boolean {
    return this.past.length > 0;
  }

  get canRedo(): boolean {
    return this.future.length > 0;
  }

  /**
   * Remembers the page if it has changed.
   *
   * @param key What was changed, for example one setting of one element. null is always a step of its own.
   * @returns Whether the page has changed.
   */
  record(page: Page, key: string | null = null, now = Date.now()): boolean {
    if (isSamePage(page, this.present)) {
      return false;
    }

    if (key === null || key !== this.lastKey || now - this.lastTime > PAUSE) {
      this.past = [...this.past, this.present].slice(-MAX_STEPS);
    }

    this.present = page;
    this.future = [];
    this.lastKey = key;
    this.lastTime = now;

    return true;
  }

  /** The website has changed the page while saving. That is not a step of the user. */
  replace(page: Page): void {
    this.present = page;
    this.lastKey = null;
  }

  undo(): Page | null {
    return this.go(this.past, this.future);
  }

  redo(): Page | null {
    return this.go(this.future, this.past);
  }

  private go(from: Page[], to: Page[]): Page | null {
    const page = from.pop();

    if (page === undefined) {
      return null;
    }

    to.push(this.present);
    this.present = page;
    this.lastKey = null;

    return page;
  }
}
