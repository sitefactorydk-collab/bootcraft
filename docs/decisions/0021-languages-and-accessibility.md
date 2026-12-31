# 21. Languages and accessibility checks

- **Date:** 31 December 2026
- **Status:** accepted

## Languages

- German uses "Sie", as Joomla's own German texts do. Danish uses "du".
- The texts of our elements stay English in `packages/elements`, because `packages/` knows no CMS. The German and Danish ones are in the language files of the component. `ElementText::key()` makes the key from the place in the definition. The same English word can so be translated in two ways: "Start" is a direction for a text, and a button for a carousel.
- `tests/Build/TranslationTest.php` asks the editor for every text that it wants, and fails if one is missing, no longer used, or has other placeholders. **A new text must be translated at once.**
- There is no English file for the texts of elements. It would be a second copy.
- `tests/joomla/languages.php` adds both languages to a test site. Joomla's own texts stay English there, because its language packages come from other servers.

**Not translated:** words that elements bring for visitors, such as "Load video", and the example texts of page templates. They become part of the page, so they need another solution. Both are under "Later ideas".

## Accessibility

- [axe-core](https://github.com/dequelabs/axe-core) checks WCAG 2.2 A and AA in the browser tests: every sample page and template at 1280 and 320 px, the editor with the settings of every element, its windows, and our screens in the administration. One test proves that it finds a mistake.
- It uses the MPL-2.0. That is compatible with the GPL, and it is only a tool: nothing of it is in the ZIP.
- What it cannot see has tests of its own: scrolling at 320 px, text with more space, a zoom of 400 percent in the editor, and high contrast in Windows.
- One rule is switched off in two places: `label-content-name-mismatch` for layers, where it also counts the names of the layers inside, and for the list of elements, where it takes the description for a part of the name.

## Safari

The project owner has decided on 31 December 2026 that tests with WebKit replace a test in Safari, because nobody has a Mac. WebKit on Linux is the same engine, but not the same program: fonts, videos, form fields and the Tab key can behave differently on a Mac or iPhone. The release notes must say that Safari itself was not tested.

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
