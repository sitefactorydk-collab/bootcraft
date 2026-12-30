# 16. Interactive elements and their scripts

- **Date:** 30 December 2026
- **Status:** accepted

## Scripts

**Accordion, tabs, carousel and modal use Joomla's own Bootstrap scripts**, as the project rules say.

The first plan was to write our own, because two copies of Bootstrap on one page disturb each other. In a test with Joomla 6.2.2, an accordion could then not be closed again. The project owner did not agree: Joomla provides Bootstrap, so a template must not bring a second copy. Whoever needs another version replaces Joomla's registration, and our elements then get that one, because they ask for it by name.

### How it stays usable for WordPress

A definition only names what it needs:

```json
"assets": { "styles": ["tabs.css"], "bootstrap": ["tab"] }
```

- `packages/` loads nothing itself. In Joomla, `AddOns::useFiles()` turns `collapse` into the asset `bootstrap.collapse`.
- The WordPress plugin will bring the files of Bootstrap (MIT) and answer the same names.
- Add-ons can use this, too. Elements that are made on the website cannot, because `data-bs-*` starts scripts.

### Our own scripts

Only for what Bootstrap does not do. They have no dependencies.

| File | Why |
|---|---|
| `accordion.ts` | Bootstrap overlooks an item that is still moving when the next one opens. It stays open, and its button says that it is closed. |
| `carousel.ts` | Slides that move by themselves need a button to stop them (WCAG 2.2.2), and Bootstrap has none. The script presses "Next slide", so Bootstrap still does the work. |
| `modal.ts` | Moves the open window to the end of the page, as Bootstrap asks for. Otherwise, it could be hidden with a closed tab or stand behind the dark background. It also keeps the Tab key inside. |
| `counter.ts` | Bootstrap has no counter. |

The progress bar needs no script.

## Reduced motion

Bootstrap's own style sheet switches its movements off. Slides do not start to move by themselves, but the visitor can start them. The counter shows its number at once.

## Without JavaScript

All content can be read: `@media (scripting: none)` shows closed items, all panels, all slides and the content of windows. The counter has its real number in the HTML.

## What the preview shows

No script runs there, as with all other elements. At the beginning, it looks like the page for a new visitor: the first tab, the first slide, closed items, and only the button of a modal.

**If something hidden is selected, the editor shows it**, whether by a click on a tab, in the layers or after undo. It switches to that tab or slide, and opens the item or window. A window stands in the page then, not in front of it. Nothing of this is saved, and it is not a step in the history. What was opened closes again when something else is selected. Tabs and slides stay.

## New in the template language

- **`label`:** what an element shows in another place, inside the element around it. The tab belongs to the element `tab`, but stands in the list above all panels. The element around it says where, with `{"slot": "labels"}`. So the name of a tab is a setting of the tab, and moves and disappears with it.
- **`{"current": true}`:** the element that is shown first. For visitors, that is the first one. In the editor, it is the one that somebody works on.
- **`{"target": "panel"}`:** an id with `#` in front, as Bootstrap wants it. With `"of": "parent"`, it is an id of the element around it.

The alternative was lists in the settings, as in the FAQ. Then a tab could only hold text, and no other elements.

The page format stays version 2.

## Elements

- **Accordion item, tab and slide are elements of their own**, so everything can stand inside. In the list of elements, they come after the one they belong to.
- An element that can only contain one kind of others comes with two of them. This also applies to add-ons.
- The buttons of the carousel stand below the slides. On them, as in Bootstrap, white arrows could not be seen on a light image.
- A counter stores the number as visitors read it, such as `1,250+`. Only the digits count, so it does not matter how a language writes numbers.

- **The list of tabs is a `div`, not a `ul`.** The menu module of Joomla 5.4 takes every list with the class `nav` for a menu, and adds places where the Tab key stops.

## Limits

- A carousel inside a carousel and a modal inside a modal do not work, because Bootstrap does not support them. The descriptions say so.
- Every item of an accordion has its own heading level.
