# 12. The interface of the editor

- **Date:** 30 December 2026
- **Status:** accepted. It continues [decision 0006](0006-visual-editor.md).

## Undo is ours

- The history holds whole pages in our own format, up to 100 steps. Everything that did not change is shared between them, so a step needs little memory.
- Showing another step changes only the elements that are different. Nothing flickers or scrolls.
- Typing in one field is one step until there is a pause of a second.
- **Ctrl+Z always means this history, also in text fields.** The undo of the browser knows only one field, and nothing about an element that was just added.
- Saving does not clear the history. If the website removes formatting on saving, that is not a step.

## GrapesJS had its own shortcuts after all

Decision 0006 says that they are off. They were not: GrapesJS merges its defaults into an empty list. Its Ctrl+Z, Delete and single letters worked in the preview from version 0.4 to 0.8.1. They are now removed after the start, and a test checks it.

It also moved the whole preview with the space key, unless a text field had the focus. This is off as well.

This is what decision 0008 asked to look at. The layer tree, undo, and copy and paste do not work against GrapesJS. They stand beside it and use only our format. **GrapesJS stays.**

## Copy and paste

- What is copied is kept in the browser (`localStorage`), so it can be pasted into other pages of the same website. The clipboard of the computer is not used: a button may not read it, and copying an element would replace what the user has there.
- A copy gets new ids. It is refused if its element has another version by now, is missing, or may not contain what is inside.
- Elements that are not available here cannot be copied, because only the website knows what they are. Moving, deleting and undo work.
- What is copied stays in the browser after logging out. On a shared computer, the next user of that browser could paste it.

## Writing on the page

- A double-click, or F2, makes the text of a setting editable in the preview. Texts in lists and empty texts are written in the panel.
- Formatted text uses the same code and the same buttons as the panel. What the browser makes of the typing is cleaned in the same way.

## Dropping

Any element can be dropped onto empty space, and gets a section. In 0.8, only sections could, and nothing said why. A column still needs a row, except on an empty page.

## Keyboard

- Shortcuts for elements do nothing while the user types. There are none with a single letter, because speech input would trigger them (WCAG 2.1.4).
- In the layers, the element with the focus is also the selected one. So all shortcuts work there.
- F6 goes to the next area. The preview is not one of them: everything in it can be reached through the layers.

## Opening

The editor can be used once the style sheets of the preview are there (after 5 seconds at the latest) and GrapesJS reacts to clicks. Before, the page moved under the mouse, and the first click could get lost.

## Not included

- Selecting several elements at once.
- Pasting into another website. That belongs to import and export (3.3).
