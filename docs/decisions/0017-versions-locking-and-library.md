# 17. Versions, two people on one page, and the library

- **Date:** 31 December 2026
- **Status:** accepted

## Versions: Joomla's table, our own screen

The project rules say to use Joomla's versioning. We use its table (`#__history`) and its options (on or off, and how many). `PageHistory` writes and reads it through Joomla's `ContentHistory` table.

**We do not use its "Versions" window or its way to restore:**

- In Joomla 5.4, restoring writes into the table of pages without `PageModel::save()`. Nothing would check raw HTML, formatted text or unknown elements ([decision 0005](0005-saving-and-showing-pages.md)).
- It brings back the whole record, also the status and the access level. So somebody without the permission could publish a page.
- It shows a page as JSON, which nobody can judge.
- It works differently in 5.4 and 6. The way of 5.4 is deprecated in 6, and the interface of 6 does not exist in 5.4.

| Alternative | Why not |
|---|---|
| A table of our own | Nothing in it would be better, and Joomla's options and table exist. |
| Joomla's versioning as it is | See above. |

### How it works

- `PageModel::save()` keeps a version whenever the content has changed, whoever saves: the editor or an AI app.
- It also keeps what was there before if there is no version of it. So nothing from before 0.14, or from a time without versions, is lost.
- **Restoring is not an action of the server.** The editor reads a version, shows it as one step in its history, and the user saves it like any other change. All checks and permissions apply: a version with raw HTML does not come back without the permission for it, and one with an element of a missing add-on cannot be saved until the add-on is back.
- A version holds the content and, for other tools, the title. Status, address and permissions are not part of it.
- By default, 50 are kept for each page.

## Two people on one page

1. **Joomla's check-out** reserves a page for whoever opens it. Others see who it is, and since when, and stay in the list.
2. **Every save says what it is based on**: a hash of the content that the editor has got. If something else is stored by now, nothing is saved, and the answer (409) says who has saved, and holds the page as it is now. The form for the settings does the same with a hash of the settings.

The first alone is not enough: an administrator can release a page that is still open somewhere, and the same person can open it in two windows.

- If somebody else has the page now, it cannot be saved at all, not even on purpose. Closing the editor does not release it for that person either.
- The user decides: keep editing, show the other version (undo brings the own one back), or replace it.
- An editor that does not say what it is based on is refused.
- A save whose answer got lost can be sent again: the same content is never a conflict.
- **Saving the same page is done one after the other**, with a named lock of the database (`GET_LOCK`). Otherwise, two saves at the same moment would both see that nothing has changed. A transaction does not work, because Joomla locks its table of permissions while saving, which ends it. On a cluster of database servers that all accept changes, this lock only applies to one of them.
- AI apps go the same way. Before, there was a short moment between their check and saving.

## The library

- **A saved section is stored as a page with one section**, in the table `#__sfpagebuilder_sections`. So the same code checks, migrates and shows it.
- What is added is a copy with new ids, as with copy and paste. Components that change everywhere at once are milestone 4.5.
- Everybody who works on pages shares the sections. Saving one needs `core.create`, deleting one of somebody else needs `core.delete`. There is no new permission.
- **Page templates are data** in `packages/elements/templates`: a title, a description and a page. Older ones are migrated like any page. They contain advice instead of invented facts, no images, and nothing from other websites. Tests check that everybody can save them, and that their headings are in order.

## The preview

`page-preview.ts` shows the HTML that the server makes for visitors, in a frame without scripts and without contact to other websites. It has the same limits as raw HTML in the editor ([decision 0015](0015-raw-html-and-other-content-elements.md)), and the same test attacks it.

## How it stays usable for WordPress

The shared editor knows none of this about Joomla. `Host` in `packages/editor/src/host.ts` has:

| In the editor | Joomla | WordPress, later |
|---|---|---|
| `versions.list()`, `versions.read()` | `#__history` | its own revisions |
| `save(page, revision)` with `conflict` in the answer | hash and check-out | hash and post lock |
| `library` | `#__sfpagebuilder_sections` | a post type |

`versions` and `library` can be left out. The buttons are then not there. The templates and their class are shared PHP without Joomla.

## Not included

- Comparing two versions, naming them, and versions of the settings or of the global colours and fonts.
- Renaming or replacing a saved section.
- Telling somebody at once that the page was released. The editor finds out when it saves.
