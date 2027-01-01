# 23. Modules and custom fields

- **Date:** 1 January 2027
- **Status:** accepted

## Custom fields: an element that shows one

**Decided by the project owner on 1 January 2027**, after this comparison:

| Option | For | Against |
|---|---|---|
| **An element "Custom field" in the layouts of articles (chosen)** | Solves what was missing: where a field appears. Joomla checks the access and makes the HTML, so every type of field works. No change of the database | Shows a whole field. Its value cannot be used inside another element before 4.1 |
| A new type of field that holds a layout | Layouts for contacts, users and others | Storage, versions, locks and permissions for every kind of content. Joomla saves values of fields past our checks |
| Custom fields for our own pages | Useful for lists of pages | Nothing could show them before 4.1 and 4.2 |
| Only explain `{field 4}` | Works in articles already | People must know the number, and the editor shows the code |

- **The layout holds the name of the field**, not its number. The number is another one on every website, so export and import (3.3) would break. If somebody changes the name of a field, it has to be chosen again.
- **Shared code knows only `FieldValues`:** a name goes in, HTML comes out. `ArticleFields` is Joomla's part. WordPress can use its own fields in the same way.
- **The HTML is trusted, as Joomla trusts it.** The plugin of each field makes it. Nothing of it is stored in the layout.
- **In the editor, the value is in a frame without scripts**, like raw HTML. A field can hold whatever its plugin makes, and it must not run with the rights of the person who edits.
- **The readable copy of an article leaves the element out.** A copied value would be wrong after the next change, and a code would be seen in feeds. Joomla shows and searches fields by itself.
- Only our own elements can have a setting of the type `field`. This can be opened later.

## The module has a layout of its own

`mod_bootcraft` shows a layout in any position. Its content is in the new table `#__bootcraft_modules`.

| Alternative | Why not |
|---|---|
| Joomla's column for the content of modules | Whoever may edit modules, also through a web service, could change the layout without our checks, also raw HTML. It holds only 64 KB |
| A module that shows one of our pages | Every sidebar would need a page with an address of its own, which search engines could find |

- **No readable copy.** Without Bootcraft, Joomla cannot show a module of it in any case.
- **The same editor.** `SavesContent` and `AttachedController` hold what articles and modules have in common.
- **Permissions:** Joomla's permission to edit this module, access to Joomla's modules, and access to Bootcraft. Raw HTML needs its own, also when a module is copied. Otherwise, the copy is empty, and the user is told.
- **Copies:** Joomla has three ways to copy a module, and no event that names the original. But all of them load a record and store it again as a new one, so the plugin remembers what was loaded.
- **Not in Joomla's cache for modules.** Changes of colours, fonts and elements would appear late.

## Several layouts on one page

Before, there was only one layout on a page. Two copies of a module have the same ids, and then an accordion in one would open that in the other, and styles would mix. `Page::withIdPrefix()` puts the number of the module in front of every id, only when it is shown. Pages and articles stay as they were.

## Cassiopeia

`modules.spec.ts` measures a layout with columns and a large gap in all 16 positions, on a phone, a tablet and a computer, in three browsers: nothing is wider than the window, nothing leaves its position, and no part of the website covers another.

It found one mistake: Cassiopeia gives containers less padding than Bootstrap, so that rows with a large gap were 4 pixels wider than a phone. The module now cuts that off (`overflow-x: clip`).

In the positions `menu` and `search`, Cassiopeia itself shows dark text on a dark background. The guide says so. We do not change colours of templates.

## Worth knowing

PHP does not distinguish upper and lower case in names of classes. A field `ModuleLayout` of ours replaced Joomla's `Modulelayout`, and no module could be saved. So names of our fields must differ from Joomla's in more than that.

## Not included

- The editor on the website itself, and AI access to modules.
- Custom fields of articles in a module that stands next to the article.
- Content plugins such as `{loadposition}` in modules.
