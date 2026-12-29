# 5. How Joomla saves and shows pages

- **Date:** 29 December 2026
- **Status:** accepted

## Pages with an element of a missing add-on

A page can still be edited and saved while an add-on is disabled. `PageReader::read()` gets the saved version of the page too. It accepts an unknown element only if the same element, with the same id, is already in the saved page and stands in the same kind of place. It can be moved or deleted, but not changed, copied or added. Nothing is lost, and nothing unchecked gets in.

The editor (1.4) must therefore keep such an element exactly as it is.

## One place where content is checked

`PageModel::prepareTable()` checks everything that is saved, whoever sends it. The editor and the MCP server must save through `PageModel::save()`, never through the table.

Joomla's text filters run on formatted text that is new or changed. Unchanged text is left alone, so a user with fewer rights does not damage what an administrator wrote.

## Permissions

- Pages have their own permissions, below those of the component. As everywhere in Joomla, a page can take away what the component allows, but cannot allow what the component denies.
- Joomla does not check who may change the permissions of an item. `PageModel::save()` does: only users with "Configure ACL & Options" (`core.admin`) for the component.
- Pages can only be deleted from the trash.

## Addresses

- A page with a menu item has the address of the menu item. Any other page has `/component/sfpagebuilder/page/5-my-page`.
- An alias is unique within its language, although the address contains the id. This leaves room for addresses without an id later.

## Bootstrap CSS

"Automatic" looks at the style sheets that the page is about to load, just before Joomla writes the head. If none of them contains the class names of Bootstrap 5, it loads Joomla's own copy before all others. It cannot see CSS that a template writes directly into its HTML, or that a style sheet imports. The other two choices exist for that.

The public page is not stored in Joomla's component cache, because this check would then be skipped.

## Not included

Categories, revisions, and content plugins such as `{loadposition}` on pages.
