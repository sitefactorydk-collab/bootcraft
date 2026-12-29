# 8. Review of the proof of concept

- **Date:** 29 December 2026
- **Status:** accepted

**The architecture holds.** Phase 2 can build on it. The review found faults, but in details, not in the structure. They are fixed in version 0.5.0.

## Is GrapesJS still the right choice?

**Yes, as the canvas only.**

- We use it for four things: showing elements in a frame, selecting them, dragging them, and finding the place to drop them. Building that ourselves would take far longer than it saves.
- It is replaceable. It never touches what is stored, and only 5 files of the editor use it. Pages would not change with another canvas.
- It is maintained: at least 7 releases from July to November 2026. The core is still BSD-3-Clause. `npm audit` reports nothing for 0.23.9, and its known [cross-site scripting faults](https://advisories.gitlab.com/pkg/npm/grapesjs/CVE-2022-21802) were in versions before 0.19.5.
- The browser tests confirm that it sends nothing to other servers with our settings.

The price is known: most of the 1.2 MB of JavaScript (314 KB compressed) is GrapesJS, with parts that we do not use. Only the editor loads it, never the public page. It also behaves in unexpected ways, which cost time in 1.4 and again here. Its maker sells the Studio SDK, so the free core could get less attention.

**Look at this again** if the licence changes, if there is no release for a year, or if milestone 2.1 has to work against GrapesJS for the layer tree, undo, or copy and paste.

## Does the page format need changes?

**The structure stays: `schemaVersion` 1, and no element gets a new version.** Three rules were too loose and are now part of the format:

1. **Formatted text has one structure.** Paragraphs, headings and lists are never inside a paragraph, a heading or formatting such as bold. Lists contain only entries. Before, `<b><p>Text</p></b>` was bold in the preview but not on the public page, because browsers and PHP repair such HTML in different ways. The text is now saved in the form in which it is shown. A test with 3,000 random texts checks that the editor, PHP and the browser agree.
2. **Text with tags nested more than 100 levels deep is refused.** PHP's parser gives up at 256 levels, and the rest of the text was lost without a message.
3. **What a missing add-on has saved is kept exactly.** Empty objects (`{}`) became empty lists (`[]`) when the page was saved.

Pages from 0.4 stay valid. Text with the old structure is corrected when it is read, and stored that way with the next save.

What the next milestones need fits in without a change to existing pages:

| Need | How it fits |
|---|---|
| Lists inside lists, colours (2.0c) | New kinds of settings |
| Styles for every element (2.2) | Shared settings in `props`, or a new key on every element with `schemaVersion` 2. To be decided in 2.2 |
| Links that survive a move to another site (3.3, 5.2) | An optional key next to `url` in a link |

There is no code yet that brings a page from one `schemaVersion` to the next, because there is only one. It belongs in `PageReader::decode()`. It must also cover elements of missing add-ons, which are taken from the JSON unchanged.

## Is the shared code really free of Joomla?

**Yes.**

- **PHP:** a test reads every file in `packages/` and allows only PHP itself and our own packages. It does not depend on a list of Joomla names.
- **TypeScript:** until now, a test only searched for names. It now also checks every import: only files of the same package and GrapesJS are allowed.
- **In practice:** the unit tests read, check and render all sample pages without Joomla.

The connection to Joomla is small: the interface `LinkResolver` in PHP, the interface `Host` in TypeScript, and a function for the text filter. Interfaces for media, users and dynamic data come with the milestones that need them. The real proof is milestone 5.1.

One dependency on the CMS is in the content, not in the code: a link to another page is stored as Joomla's own address (`index.php?option=...`). WordPress cannot use it. See the table above.

## Security review

Checked in the code and with requests to real Joomla 5.4.12 and 6.2.2 sites:

| Part | Result |
|---|---|
| `page.saveContent` | Needs a form token, a page that the user has opened, and the permission, in this order. Does not accept content from an address. Does not exist on the public site. |
| Settings form | Cannot change the content, author or lock, whatever is sent. Changes to permissions need the right to configure the component. |
| `view=canvas` | Public, but shows only an empty page in the site's template. |
| Pasting and dropping | Pasted HTML is cleaned before it gets into the editor. HTML, text and addresses dropped onto the canvas are ignored. |
| Formatted text | Written again from a list of allowed tags and attributes, on saving and on showing. No random text got anything else through. |
| Broken text | Certain broken tags could keep the server busy for a long time. Fixed. The worst cases found now take as long as an ordinary page of the same size: about 3 seconds for 5 MB. |

**Remaining risks, all known:**

- If two people save the same page, the last one wins. Milestone 2.5.
- Users who may edit pages can make pages of up to 5 MB, which are slow to show.
- This was a review by the developer (Claude), not by an independent person. That belongs before the public beta (2.6).
