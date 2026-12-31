# 21. Accessibility checks, and English only

- **Date:** 31 December 2026
- **Status:** accepted

## English only

The project owner has decided on 31 December 2026 that the component is only in English. The plan asked for German and Danish, too.

- Others must be able to translate it easily. So all texts are in Joomla's language files with constants, also those of elements, styles, icons and page templates. [Translate Bootcraft](../translating.md) explains how.
- The texts of elements are defined in `packages/elements`, which knows no CMS. `composer texts` copies them into the English language file, and `LanguageFileTest` fails if the two differ.
- Joomla leaves out the language files of a component if a translation is in its own language folder. Texts that the translation lacks would then show as constants. The two `Dispatcher` classes load ours first. On the screen "Options", Joomla does this itself, and constants can still appear.
- Complete translations into both languages were made, but nobody has read them. They are in the Git history, in commit `6f018c3`, together with a test that no text is missing.

## Accessibility

- [axe-core](https://github.com/dequelabs/axe-core) checks WCAG 2.2 A and AA in the browser tests: every sample page and template at 1280 and 320 px, the editor with the settings of every element, its windows, and our screens in the administration. One test proves that it finds a mistake.
- It uses the MPL-2.0. That is compatible with the GPL, and it is only a tool: nothing of it is in the ZIP.
- What it cannot see has tests of its own: scrolling at 320 px, text with more space, a zoom of 400 percent in the editor, and high contrast in Windows.
- One rule is switched off in two places: `label-content-name-mismatch` for layers, where it also counts the names of the layers inside, and for the list of elements, where it takes the description for a part of the name.

## Safari

The project owner has decided on 31 December 2026 that tests with WebKit replace a test in Safari, because nobody has a Mac. WebKit on Linux is the same engine, but not the same program: fonts, videos, form fields and the Tab key can behave differently on a Mac or iPhone. The release notes must say that Safari itself was not tested.

**Known problem:** in WebKit, the preview "Large desktop" can keep the look of "Desktop" if you choose one after the other. The frame has the right width, and `matchMedia` agrees, but the style rules from 1400 px on are not applied. If "Large desktop" is chosen first, they are. A new style sheet in the frame does not help. The public page is right. One test leaves this step out in WebKit.

## Screen reader

Nobody has tested with one yet. [The tasks are ready](../user-tests/2.6b-screen-reader.md). Automatic checks do not replace this.

## Found and fixed

| Problem | Weight |
|---|---|
| On phones, the notice before a video was cut off, together with the button to load it | Serious |
| With high contrast in Windows, the selected tab, the current slide, the selected layer and the bar of a progress bar could not be seen | Serious |
| With a zoom of 400 percent, only the buttons at the top of the editor were left on the screen | Serious |
| In Safari, the preview for a tablet showed the page as on a phone, if scrollbars are always visible | Serious |
| In Safari, a new list in the text editor stayed empty, and the text went above it | Serious |
| In Safari, icons that were found with the search could not be reached with the Tab key | Serious |
| Descriptions in the list of elements were cut off, and only the mouse could show the rest | Minor |
| Not accessibility: in full Chrome, an `<iframe>` in raw HTML opened a connection to its server while editing, before the policy blocked it. Nothing was loaded or sent. Earlier handovers took the failing test for a problem of the workspace. | Medium |
